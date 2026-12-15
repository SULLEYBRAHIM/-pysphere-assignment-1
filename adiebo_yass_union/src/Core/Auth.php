<?php
declare(strict_types=1);

namespace Ayu\Core;

/** Authentication: sign in, lockout, throttling and password policy. */
final class Auth
{
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;
    public const IP_FAILURE_LIMIT = 25;

    private ?array $user = null;
    private bool $loaded = false;

    public function __construct(private readonly Database $db)
    {
    }

    public function user(): ?array
    {
        if (!$this->loaded) {
            $this->loaded = true;
            if (!empty($_SESSION['uid'])) {
                $this->user = $this->db->one(
                    'SELECT id, username, full_name, email, role, member_id, must_change_password, active
                     FROM users WHERE id = ? AND active = 1',
                    [(int) $_SESSION['uid']]
                );
                if ($this->user === null) {
                    unset($_SESSION['uid']);
                }
            }
        }
        return $this->user;
    }

    public function id(): ?int
    {
        return isset($this->user()['id']) ? (int) $this->user()['id'] : null;
    }

    public function can(string $permission): bool
    {
        $user = $this->user();
        return $user !== null && Permissions::allows($user['role'], $permission);
    }

    /** @return array|string user row on success, otherwise an error message */
    public function attempt(string $username, string $password, string $ip): array|string
    {
        $recentIpFailures = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND success = 0 AND created_at > (NOW() - INTERVAL 15 MINUTE)',
            [$ip]
        );
        if ($recentIpFailures >= self::IP_FAILURE_LIMIT) {
            return 'Too many failed sign-in attempts from this device. Wait 15 minutes and try again.';
        }

        $user = $this->db->one('SELECT * FROM users WHERE username = ?', [$username]);
        $locked = $user && $user['locked_until'] && strtotime((string) $user['locked_until']) > time();
        // Always run a hash check so response time does not reveal whether a username exists.
        $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ7Gz0x6bJ5jY8wqVHk7m0J1yQ4D1x2a';
        $valid = password_verify($password, $hash);

        $this->db->insert('login_attempts', [
            'username'   => mb_substr($username, 0, 60),
            'ip_address' => $ip,
            'success'    => ($user && $valid && !$locked && $user['active']) ? 1 : 0,
        ]);

        if (!$user || !$user['active']) {
            return 'Incorrect username or password.';
        }
        if ($locked) {
            return 'This account is temporarily locked after repeated failed attempts. Try again later or ask the administrator to unlock it.';
        }
        if (!$valid) {
            $this->db->run(
                'UPDATE users SET failed_attempts = failed_attempts + 1,
                    locked_until = IF(failed_attempts + 1 >= ?, NOW() + INTERVAL ? MINUTE, locked_until)
                 WHERE id = ?',
                [self::MAX_FAILED_ATTEMPTS, self::LOCK_MINUTES, $user['id']]
            );
            return 'Incorrect username or password.';
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }
        $this->db->run('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$user['id']]);
        return $user;
    }

    public function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        unset($_SESSION['_csrf']);
        $this->loaded = false;
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $this->user = null;
    }

    /** @return string|null error message, or null if the password is acceptable */
    public static function passwordProblem(string $password, string $username = ''): ?string
    {
        if (strlen($password) < 10) {
            return 'Use at least 10 characters.';
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Include upper-case and lower-case letters and at least one number.';
        }
        if ($username !== '' && stripos($password, $username) !== false) {
            return 'The password must not contain your username.';
        }
        return null;
    }

    public static function temporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 14; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        // Guarantee the policy classes.
        return $out . chr(random_int(65, 90)) . chr(random_int(97, 122)) . random_int(2, 9);
    }
}
