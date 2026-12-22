<?php
declare(strict_types=1);

namespace App\Core;

/** The signed-in user and what they may do. */
final class Auth
{
    private static ?array $user = null;
    private static array $permissions = [];

    /**
     * Loads the user on every request, so disabling an account or changing its
     * password takes effect at once on every device.
     */
    public static function load(): void
    {
        self::$user = null;
        self::$permissions = [];
        if (empty($_SESSION['user_id'])) {
            return;
        }
        $user = Database::one(
            'SELECT u.*, r.slug AS role, r.name AS role_name, m.id AS member_id, m.member_no, m.photo
               FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN members m ON m.user_id = u.id
              WHERE u.id = ?', [$_SESSION['user_id']]);
        if (!$user || $user['status'] !== 'active' || (int) $user['session_version'] !== ($_SESSION['session_version'] ?? 0)) {
            Session::reset();
            return;
        }
        self::become($user);
    }

    /** Acts as $user for this request only (used by load(), cron and tests). */
    public static function become(?array $user): void
    {
        self::$user = $user;
        self::$permissions = $user === null ? [] : Database::column(
            'SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', [$user['role_id']]);
    }

    public static function signIn(array $user): void
    {
        session_regenerate_id(true); // stops session fixation
        $_SESSION = [
            'user_id'         => (int) $user['id'],
            'session_version' => (int) $user['session_version'],
            'signed_in_at'    => time(),
            'last_seen'       => time(),
        ];
        Database::update('users', ['last_login_at' => Clock::now()], 'id=?', [$user['id']]);
        self::load();
    }

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::$user === null ? null : (int) self::$user['id'];
    }

    public static function isMember(): bool
    {
        return (self::$user['role'] ?? '') === 'member';
    }

    public static function isSuper(): bool
    {
        return (self::$user['role'] ?? '') === 'super_admin';
    }

    public static function can(string $permission): bool
    {
        if (self::$user === null || self::isMember()) {
            return false; // members use the portal routes, never staff permissions
        }
        return self::isSuper() || in_array($permission, self::$permissions, true);
    }

    public static function require(string $permission): void
    {
        if (!self::can($permission)) {
            throw new HttpException(403, 'Your account does not have access to this.');
        }
    }

    /** Portal pages: the member's own ID, never one from the URL. */
    public static function memberId(): int
    {
        if (!self::isMember() || empty(self::$user['member_id'])) {
            throw new HttpException(403, 'This page is for members.');
        }
        return (int) self::$user['member_id'];
    }
}
