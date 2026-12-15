<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\Auth;
use Ayu\Core\DomainException;
use Ayu\Core\Permissions;

final class UserService extends Service
{
    /** @return string the one-time temporary password */
    public function create(array $d, int $actorId): string
    {
        $this->actor($actorId, 'users.manage');
        $this->validateAccount($d);
        $password = Auth::temporaryPassword();
        $id = $this->db->insert('users', [
            'username' => strtolower($d['username']), 'full_name' => $d['full_name'], 'email' => $d['email'] ?? null,
            'role' => $d['role'], 'member_id' => $d['member_id'] ?? null,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 1,
        ]);
        $this->audit($actorId, 'user.created', 'user', $id, ['username' => $d['username'], 'role' => $d['role']]);
        return $password;
    }

    /** First administrator, created by the setup wizard or CLI with a chosen password. */
    public function createInitialAdmin(string $username, string $fullName, string $password): int
    {
        if ((int) $this->db->value('SELECT COUNT(*) FROM users') > 0) {
            throw new DomainException('The system already has user accounts.');
        }
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
            throw new DomainException('Username must be 3-60 lower-case letters, numbers, dots, dashes or underscores.');
        }
        if ($problem = Auth::passwordProblem($password, $username)) {
            throw new DomainException($problem);
        }
        $id = $this->db->insert('users', [
            'username' => $username, 'full_name' => $fullName, 'role' => 'admin',
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 0,
            'password_changed_at' => date('Y-m-d H:i:s'),
        ]);
        $this->app->audit->log($id, 'system.installed', 'user', $id);
        return $id;
    }

    public function update(int $userId, array $d, int $actorId): void
    {
        $this->actor($actorId, 'users.manage');
        $this->validateAccount($d, $userId);
        if ($userId === $actorId && $d['role'] !== 'admin') {
            throw new DomainException('You cannot remove your own administrator role.');
        }
        $this->guardLastAdmin($userId, $d['role'] === 'admin');
        $this->db->update('users', [
            'full_name' => $d['full_name'], 'email' => $d['email'] ?? null,
            'role' => $d['role'], 'member_id' => $d['member_id'] ?? null,
        ], 'id = ?', [$userId]);
        $this->audit($actorId, 'user.updated', 'user', $userId, ['role' => $d['role']]);
    }

    public function resetPassword(int $userId, int $actorId): string
    {
        $this->actor($actorId, 'users.manage');
        $password = Auth::temporaryPassword();
        $n = $this->db->update('users', [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 1,
            'failed_attempts' => 0, 'locked_until' => null,
        ], 'id = ?', [$userId]);
        if ($n === 0) {
            throw new DomainException('User not found.');
        }
        $this->audit($actorId, 'user.password_reset', 'user', $userId);
        return $password;
    }

    public function setActive(int $userId, bool $active, int $actorId): void
    {
        $this->actor($actorId, 'users.manage');
        if ($userId === $actorId) {
            throw new DomainException('You cannot deactivate your own account.');
        }
        if (!$active) {
            $this->guardLastAdmin($userId, false);
        }
        $this->db->update('users', ['active' => $active ? 1 : 0], 'id = ?', [$userId]);
        $this->audit($actorId, $active ? 'user.activated' : 'user.deactivated', 'user', $userId);
    }

    public function unlock(int $userId, int $actorId): void
    {
        $this->actor($actorId, 'users.manage');
        $this->db->update('users', ['failed_attempts' => 0, 'locked_until' => null], 'id = ?', [$userId]);
        $this->audit($actorId, 'user.unlocked', 'user', $userId);
    }

    public function changeOwnPassword(int $userId, string $current, string $new, string $confirm): void
    {
        $u = $this->db->one('SELECT username, password_hash FROM users WHERE id = ? AND active = 1', [$userId]);
        if (!$u || !password_verify($current, $u['password_hash'])) {
            throw new DomainException('Your current password is incorrect.');
        }
        if ($new !== $confirm) {
            throw new DomainException('The new passwords do not match.');
        }
        if (hash_equals($current, $new)) {
            throw new DomainException('Choose a password different from the current one.');
        }
        if ($problem = Auth::passwordProblem($new, $u['username'])) {
            throw new DomainException($problem);
        }
        $this->db->update('users', [
            'password_hash' => password_hash($new, PASSWORD_DEFAULT), 'must_change_password' => 0,
            'password_changed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$userId]);
        $this->audit($userId, 'user.password_changed', 'user', $userId);
    }

    private function validateAccount(array $d, ?int $existingId = null): void
    {
        if ($existingId === null && !preg_match('/^[a-z0-9._-]{3,60}$/', strtolower($d['username'] ?? ''))) {
            throw new DomainException('Username must be 3-60 letters, numbers, dots, dashes or underscores.');
        }
        if (!isset(Permissions::ROLES[$d['role']])) {
            throw new DomainException('Choose a valid role.');
        }
        if ($d['role'] === 'member' && empty($d['member_id'])) {
            throw new DomainException('Member self-service accounts must be linked to a member record.');
        }
    }

    private function guardLastAdmin(int $userId, bool $staysAdmin): void
    {
        if ($staysAdmin) {
            return;
        }
        $isAdmin = $this->db->value("SELECT role FROM users WHERE id = ?", [$userId]) === 'admin';
        $admins = (int) $this->db->value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1");
        if ($isAdmin && $admins <= 1) {
            throw new DomainException('At least one active administrator account must remain.');
        }
    }
}
