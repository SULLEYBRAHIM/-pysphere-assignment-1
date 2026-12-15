<?php
declare(strict_types=1);

namespace Ayu\Core;

/**
 * Role-based access control. Every route and every service action names one
 * permission from this table. Changing who can do what happens here only.
 */
final class Permissions
{
    public const ROLES = [
        'admin'     => 'System administrator',
        'president' => 'President',
        'secretary' => 'Secretary',
        'treasurer' => 'Treasurer',
        'pro'       => 'Public relations officer',
        'auditor'   => 'Internal auditor',
        'member'    => 'Member (self-service)',
    ];

    private const EXEC = ['admin', 'president', 'secretary', 'treasurer', 'pro', 'auditor'];
    private const FINANCE_READ = ['admin', 'president', 'treasurer', 'secretary', 'auditor'];

    private const MATRIX = [
        'dashboard.view'       => self::EXEC,
        'members.view'         => self::EXEC,
        'members.manage'       => ['admin', 'secretary'],
        'households.view'      => self::EXEC,
        'households.manage'    => ['admin', 'secretary'],
        'campaigns.view'       => self::EXEC,
        'campaigns.manage'     => ['admin', 'president', 'treasurer'],
        'obligations.waive'    => ['admin', 'president'],
        'payments.view'        => self::FINANCE_READ,
        'payments.record'      => ['admin', 'treasurer'],
        'payments.review'      => ['admin', 'president'],
        'reversals.view'       => self::FINANCE_READ,
        'reversals.request'    => ['admin', 'treasurer'],
        'reversals.review'     => ['admin', 'president'],
        'expenses.view'        => self::FINANCE_READ,
        'expenses.request'     => ['admin', 'treasurer', 'secretary'],
        'expenses.approve'     => ['admin', 'president'],
        'expenses.pay'         => ['admin', 'treasurer'],
        'banking.view'         => ['admin', 'president', 'treasurer', 'auditor'],
        'banking.manage'       => ['admin', 'treasurer'],
        'ledger.view'          => ['admin', 'president', 'treasurer', 'auditor'],
        'reports.view'         => self::FINANCE_READ,
        'meetings.view'        => self::EXEC,
        'meetings.manage'      => ['admin', 'secretary'],
        'welfare.view'         => self::EXEC,
        'welfare.manage'       => ['admin', 'secretary'],
        'announcements.view'   => [...self::EXEC, 'member'],
        'announcements.manage' => ['admin', 'secretary', 'pro'],
        'assets.view'          => self::EXEC,
        'assets.manage'        => ['admin', 'secretary'],
        'documents.view'       => self::EXEC,
        'documents.manage'     => ['admin', 'secretary'],
        'elections.view'       => self::EXEC,
        'elections.manage'     => ['admin', 'secretary'],
        'users.manage'         => ['admin'],
        'settings.manage'      => ['admin'],
        'audit.view'           => ['admin', 'auditor'],
        'portal.view'          => ['member'],
        'account.self'         => [...self::EXEC, 'member'],
    ];

    public static function allows(?string $role, string $permission): bool
    {
        if ($role === null) {
            return false;
        }
        return in_array($role, self::MATRIX[$permission] ?? [], true);
    }

    /** @return array<string, list<string>> */
    public static function matrix(): array
    {
        return self::MATRIX;
    }
}
