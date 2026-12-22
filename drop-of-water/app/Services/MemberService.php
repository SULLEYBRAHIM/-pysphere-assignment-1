<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\Money;
use App\Core\RuleException;

/** Registration, edits, account status and portal logins. */
final class MemberService
{
    private const PROFILE = ['full_name', 'gender', 'date_of_birth', 'phone', 'email', 'address', 'occupation', 'next_of_kin', 'next_of_kin_contact', 'collector_id'];

    /**
     * @param array $in profile fields plus registration_date, plan_id|null, daily_amount (pesewas), start_mode, start_date, portal
     * @return array{id:int,member_no:string,password:?string}
     */
    public static function register(array $in, ?array $photo = null): array
    {
        return Database::transaction(static function () use ($in, $photo): array {
            self::uniquePhone($in['phone']);
            $now = Clock::now();
            $memberNo = Sequence::memberNo($in['registration_date']);
            $id = Database::insert('members', array_intersect_key($in, array_flip(self::PROFILE)) + [
                'member_no' => $memberNo, 'registration_date' => $in['registration_date'], 'created_by' => Auth::id(), 'created_at' => $now,
            ]);
            $start = $in['start_mode'] === 'first_payment' ? null : $in['start_date'];
            Database::insert('member_accounts', ['member_id' => $id, 'start_mode' => $in['start_mode'], 'contribution_start_date' => $start]);
            Database::insert('member_status_history', ['member_id' => $id, 'status' => 'Active', 'effective_from' => $in['registration_date'], 'reason' => 'Registered', 'changed_by' => Auth::id(), 'created_at' => $now]);
            PlanService::assign($id, $in['plan_id'], (int) $in['daily_amount'], $in['registration_date'], 'Registration', true);
            MemberLedger::refresh($id);
            if ($photo) {
                Database::update('members', ['photo' => self::savePhoto($photo)], 'id=?', [$id]);
            }
            $password = !empty($in['portal']) ? self::createLogin($id) : null;
            Audit::log('member.registered', "Registered {$in['full_name']} as $memberNo", 'member', $id);
            return ['id' => $id, 'member_no' => $memberNo, 'password' => $password];
        });
    }

    public static function update(int $id, array $in, ?array $photo = null): void
    {
        Database::transaction(static function () use ($id, $in, $photo) {
            $before = Database::one('SELECT * FROM members WHERE id=? FOR UPDATE', [$id]);
            self::uniquePhone($in['phone'], $id);
            $data = array_intersect_key($in, array_flip(self::PROFILE));
            if ($photo) {
                $data['photo'] = self::savePhoto($photo);
            }
            [$old, $new] = Audit::diff($before, $data);
            Database::update('members', $data + ['updated_at' => Clock::now()], 'id=?', [$id]);
            if ($before['user_id']) {
                Database::update('users', ['full_name' => $data['full_name'], 'phone' => $data['phone']], 'id=?', [$before['user_id']]);
            }
            if ($new) {
                Audit::log('member.updated', "Updated {$data['full_name']} ({$before['member_no']})", 'member', $id, $old, $new);
            }
        });
    }

    private static function uniquePhone(string $phone, int $except = 0): void
    {
        $owner = Database::value('SELECT member_no FROM members WHERE phone=? AND id<>?', [$phone, $except]);
        if ($owner) {
            throw new RuleException("This phone number already belongs to $owner.", ['phone' => "Already used by $owner."]);
        }
    }

    /** Allowed moves between statuses. Archived accounts can only come back through Closed. */
    public static function transitions(string $status): array
    {
        return [
            'Active' => ['Suspended', 'Closed'], 'Suspended' => ['Active', 'Closed'], 'Closed' => ['Active', 'Archived'], 'Archived' => ['Closed'],
        ][$status];
    }

    public static function changeStatus(int $id, string $status, string $reason): void
    {
        Database::transaction(static function () use ($id, $status, $reason) {
            $member = Database::one('SELECT m.*, a.balance FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.id=? FOR UPDATE', [$id]);
            if (!in_array($status, self::transitions($member['status']), true)) {
                throw new RuleException("An account that is {$member['status']} cannot become $status.");
            }
            if ($status === 'Closed' && $member['status'] !== 'Archived') {
                if (Money::minor($member['balance']) > 0) {
                    throw new RuleException('Pay out the remaining ' . money($member['balance']) . ' with a full withdrawal before closing the account.');
                }
                if (Database::value("SELECT 1 FROM withdrawal_requests WHERE member_id=? AND status IN ('pending','approved') UNION SELECT 1 FROM transactions WHERE member_id=? AND status='pending'", [$id, $id])) {
                    throw new RuleException('Finish the open withdrawal or pending payment before closing the account.');
                }
            }
            $now = Clock::now();
            Database::update('members', ['status' => $status, 'updated_at' => $now], 'id=?', [$id]);
            Database::insert('member_status_history', ['member_id' => $id, 'status' => $status, 'effective_from' => Clock::today(), 'reason' => $reason, 'changed_by' => Auth::id(), 'created_at' => $now]);
            // Closed and archived members lose portal access; suspended members can still look.
            if ($member['user_id']) {
                $enabled = in_array($status, ['Active', 'Suspended'], true);
                Database::run('UPDATE users SET status=?, session_version=session_version+? WHERE id=?', [$enabled ? 'active' : 'disabled', $enabled ? 0 : 1, $member['user_id']]);
            }
            MemberLedger::refresh($id);
            Audit::log('member.status', "{$member['full_name']} ({$member['member_no']}) changed from {$member['status']} to $status: $reason", 'member', $id, ['status' => $member['status']], ['status' => $status]);
            if ($status === 'Suspended') {
                NotificationService::member($id, 'account_suspended', [], "suspended:$id:" . $now, '/my');
            }
        });
    }

    /** Creates or resets the member's portal login and returns the one-time password. */
    public static function createLogin(int $id): string
    {
        return Database::transaction(static function () use ($id): string {
            $member = Database::one('SELECT * FROM members WHERE id=? FOR UPDATE', [$id]);
            if (!in_array($member['status'], ['Active', 'Suspended'], true)) {
                throw new RuleException('Closed accounts cannot have a login.');
            }
            $password = UserService::temporaryPassword();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            if ($member['user_id']) {
                Database::run("UPDATE users SET password_hash=?, must_change_password=1, status='active', session_version=session_version+1, updated_at=? WHERE id=?", [$hash, Clock::now(), $member['user_id']]);
                Audit::log('member.login_reset', "Reset the portal login of {$member['full_name']}", 'member', $id);
            } else {
                $userId = Database::insert('users', [
                    'role_id' => Database::value("SELECT id FROM roles WHERE slug='member'"), 'username' => $member['member_no'], 'full_name' => $member['full_name'],
                    'phone' => $member['phone'], 'password_hash' => $hash, 'must_change_password' => 1, 'created_by' => Auth::id(), 'created_at' => Clock::now(),
                ]);
                Database::update('members', ['user_id' => $userId], 'id=?', [$id]);
                Audit::log('member.login_created', "Created a portal login for {$member['full_name']}", 'member', $id);
            }
            return $password;
        });
    }

    /** Reads an uploaded image from $_FILES. Null when no file was chosen. */
    public static function upload(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $limit = (int) Config::get('max_upload_bytes');
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > $limit || !is_uploaded_file($file['tmp_name'])) {
            throw new RuleException('The picture could not be uploaded.', [$key => 'Use an image of up to ' . round($limit / 1048576) . ' MB.']);
        }
        // Decide the type from the bytes, not from the name or the browser.
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !isset($types[$info[2]]) || $info[0] > 6000 || $info[1] > 6000) {
            throw new RuleException('That file is not a usable picture.', [$key => 'Use a JPG, PNG or WebP image.']);
        }
        return ['path' => $file['tmp_name'], 'extension' => $types[$info[2]]];
    }

    /** Stores the image under a random name in storage/uploads, outside the web folder. */
    public static function savePhoto(array $photo): string
    {
        $name = bin2hex(random_bytes(16)) . '.' . $photo['extension'];
        if (!move_uploaded_file($photo['path'], BASE_PATH . '/storage/uploads/' . $name)) {
            throw new RuleException('The picture could not be saved. Check that storage/uploads is writable.');
        }
        return $name;
    }
}
