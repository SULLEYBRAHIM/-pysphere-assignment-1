<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    public static function find(int $id): ?array
    {
        return Database::one('SELECT u.*, r.slug AS role, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$id]);
    }

    public static function staff(): array
    {
        return Database::all("SELECT u.*, r.slug AS role, r.name AS role_name, (SELECT COUNT(*) FROM members m WHERE m.collector_id=u.id AND m.status<>'Archived') AS members
            FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug<>'member' ORDER BY u.status, r.id, u.full_name");
    }

    /** id => name for collector pickers. Any active staff member can collect. */
    public static function collectors(): array
    {
        return Database::pairs("SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug<>'member' AND u.status='active' ORDER BY r.slug='collector' DESC, u.full_name");
    }

    /** Sign-in name: username, e-mail, Member ID or a member's phone number. */
    public static function byLogin(string $login, ?string $phone): ?array
    {
        return Database::one('SELECT u.* FROM users u LEFT JOIN members m ON m.user_id=u.id
            WHERE u.username=? OR u.email=? OR m.member_no=? OR (? IS NOT NULL AND m.phone=?) LIMIT 1', [$login, $login, $login, $phone, $phone]);
    }
}
