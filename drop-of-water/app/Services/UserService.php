<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\RuleException;
use App\Core\Settings;
use App\Core\Validator;
use App\Models\User;

/** Sign-in, passwords and staff accounts. */
final class UserService
{
    public static function attempt(string $login, string $password): void
    {
        $login = mb_substr($login, 0, 150);
        $key = mb_strtolower($login);
        $since = Clock::shift('-' . (int) Config::get('login_lock_minutes') . ' minutes');
        // Failures since the last success for this name; every failure for this address.
        $byName = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE identifier=? AND successful=0 AND attempted_at>?
            AND id > COALESCE((SELECT MAX(id) FROM login_attempts WHERE identifier=? AND successful=1),0)', [$key, $since, $key]);
        $byIp = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND successful=0 AND attempted_at>?', [Request::ip(), $since]);
        if ($byName >= Config::get('login_max_attempts') || $byIp >= Config::get('login_max_per_ip')) {
            throw new RuleException('Too many failed attempts. Wait ' . Config::get('login_lock_minutes') . ' minutes and try again.');
        }
        $user = User::byLogin($login, Validator::normalPhone($login));
        // Verify against a dummy hash when the name is unknown, so both cases take the same time.
        $hash = $user['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $ok = password_verify($password, $hash) && $user && $user['status'] === 'active';
        Database::insert('login_attempts', ['identifier' => $key, 'ip_address' => Request::ip(), 'user_agent' => Request::agent(), 'successful' => (int) $ok, 'attempted_at' => Clock::now()]);
        if (!$ok) {
            Audit::log('auth.failed', "Failed sign-in for \"$login\"", 'user', $user ? (int) $user['id'] : null);
            throw new RuleException('The sign-in details are not correct.');
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id=?', [$user['id']]);
        }
        Auth::signIn($user);
        Audit::log('auth.login', 'Signed in', 'user', (int) $user['id']);
    }

    /** Easy to read out over the phone: no 0/O or 1/l. */
    public static function temporaryPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $password = '';
        for ($i = 0; $i < 12; $i++) {
            $set = $i % 4 === 3 ? $digits : $letters;
            $password .= ($i && $i % 4 === 0 ? '-' : '') . $set[random_int(0, strlen($set) - 1)];
        }
        return $password;
    }

    /** Sets a password, ends every other session and returns the fresh user row. */
    public static function setPassword(int $userId, string $password, bool $temporary = false): array
    {
        Database::run('UPDATE users SET password_hash=?, must_change_password=?, session_version=session_version+1, updated_at=? WHERE id=?', [password_hash($password, PASSWORD_DEFAULT), (int) $temporary, Clock::now(), $userId]);
        Database::run('UPDATE password_resets SET used_at=? WHERE user_id=? AND used_at IS NULL', [Clock::now(), $userId]);
        return Database::one('SELECT * FROM users WHERE id=?', [$userId]);
    }

    /** E-mails a one-hour reset link. Says nothing about whether the address exists. */
    public static function requestReset(string $email): void
    {
        $user = Database::one("SELECT u.* FROM users u LEFT JOIN members m ON m.user_id=u.id WHERE (u.email=? OR m.email=?) AND u.status='active' LIMIT 1", [$email, $email]);
        $recent = $user ? (int) Database::value('SELECT COUNT(*) FROM password_resets WHERE user_id=? AND created_at>?', [$user['id'], Clock::shift('-1 hour')]) : 0;
        if (!$user || $recent >= 3) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        Database::insert('password_resets', ['user_id' => $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => Clock::shift('+1 hour'), 'created_at' => Clock::now()]);
        // The link uses the saved site address, never the request's Host header.
        $link = rtrim(Settings::get('app_url'), '/') . '/reset/' . $token;
        try {
            MessageSender::email($email, 'Reset your ' . Settings::get('org_name') . ' password',
                'Dear ' . first_name($user['full_name']) . ",\n\nUse this link within one hour to choose a new password:\n$link\n\nIf you did not ask for this, ignore this message; your password stays the same.");
        } catch (\Throwable $error) {
            error_log('Password reset e-mail failed: ' . $error->getMessage());
        }
        Audit::log('auth.reset_requested', 'Asked for a password reset link', 'user', (int) $user['id'], null, null, (int) $user['id']);
    }

    public static function resetUser(string $token): ?array
    {
        return Database::one("SELECT u.*, p.id AS reset_id FROM password_resets p JOIN users u ON u.id=p.user_id WHERE p.token_hash=? AND p.used_at IS NULL AND p.expires_at>? AND u.status='active'", [hash('sha256', $token), Clock::now()]);
    }

    // ---- staff accounts ----

    /** @return string one-time password */
    public static function createStaff(array $in): string
    {
        return Database::transaction(static function () use ($in): string {
            self::uniqueLogin($in);
            self::assertRole((int) $in['role_id']);
            $password = self::temporaryPassword();
            $id = Database::insert('users', [
                'role_id' => $in['role_id'], 'username' => $in['username'], 'full_name' => $in['full_name'], 'email' => $in['email'], 'phone' => $in['phone'],
                'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 1, 'created_by' => Auth::id(), 'created_at' => Clock::now(),
            ]);
            Audit::log('user.created', "Created staff account {$in['username']} for {$in['full_name']}", 'user', $id);
            return $password;
        });
    }

    public static function updateStaff(int $id, array $in): void
    {
        Database::transaction(static function () use ($id, $in) {
            $user = self::staffMember($id);
            self::uniqueLogin($in, $id);
            self::assertRole((int) $in['role_id']);
            if ($user['role'] === 'super_admin' && (int) $in['role_id'] !== (int) $user['role_id']) {
                self::keepOneSuper($id);
            }
            $data = ['role_id' => $in['role_id'], 'username' => $in['username'], 'full_name' => $in['full_name'], 'email' => $in['email'], 'phone' => $in['phone']];
            [$old, $new] = Audit::diff($user, $data);
            Database::update('users', $data + ['updated_at' => Clock::now()], 'id=?', [$id]);
            Audit::log('user.updated', "Updated staff account {$in['username']}", 'user', $id, $old, $new);
        });
    }

    public static function setStatus(int $id, string $status): void
    {
        Database::transaction(static function () use ($id, $status) {
            $user = self::staffMember($id);
            if ($status === 'disabled') {
                if ($id === Auth::id()) {
                    throw new RuleException('You cannot disable your own account.');
                }
                if ($user['role'] === 'super_admin') {
                    self::keepOneSuper($id);
                }
            }
            Database::run('UPDATE users SET status=?, session_version=session_version+1, updated_at=? WHERE id=?', [$status, Clock::now(), $id]);
            Audit::log("user.$status", ($status === 'active' ? 'Enabled' : 'Disabled') . " staff account {$user['username']}", 'user', $id);
        });
    }

    public static function resetStaffPassword(int $id): string
    {
        $user = self::staffMember($id);
        $password = self::temporaryPassword();
        self::setPassword($id, $password, true);
        Audit::log('user.password_reset', "Reset the password of {$user['username']}", 'user', $id);
        return $password;
    }

    /** Staff only, and only a super admin may touch another super admin. */
    public static function staffMember(int $id): array
    {
        $user = User::find($id);
        if (!$user || $user['role'] === 'member') {
            throw new RuleException('Staff account not found.');
        }
        if ($user['role'] === 'super_admin' && !Auth::isSuper()) {
            throw new RuleException('Only a Super Administrator can change this account.');
        }
        return $user;
    }

    private static function assertRole(int $roleId): void
    {
        $role = Database::value('SELECT slug FROM roles WHERE id=?', [$roleId]);
        if (!$role || $role === 'member' || ($role === 'super_admin' && !Auth::isSuper())) {
            throw new RuleException('Choose a staff role.', ['role_id' => 'Choose a role from the list.']);
        }
    }

    private static function uniqueLogin(array $in, int $except = 0): void
    {
        if (Database::value('SELECT 1 FROM users WHERE username=? AND id<>?', [$in['username'], $except])) {
            throw new RuleException('That username is taken.', ['username' => 'Already in use.']);
        }
        if ($in['email'] && Database::value('SELECT 1 FROM users WHERE email=? AND id<>?', [$in['email'], $except])) {
            throw new RuleException('That email address is already on another account.', ['email' => 'Already in use.']);
        }
    }

    private static function keepOneSuper(int $except): void
    {
        if (!Database::value("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='super_admin' AND u.status='active' AND u.id<>?", [$except])) {
            throw new RuleException('The system needs at least one active Super Administrator.');
        }
    }
}
