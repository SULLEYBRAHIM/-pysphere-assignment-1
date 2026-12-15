<?php
declare(strict_types=1);

namespace Ayu\Core;

final class Settings
{
    public const DEFAULTS = [
        'org_name'                   => 'Adiebo Yass Union',
        'org_motto'                  => 'Union with Integrity',
        'org_address'                => '',
        'org_phone'                  => '',
        'org_email'                  => '',
        'receipt_prefix'             => 'AYU',
        'project_household_amount'   => '1000.00',
        'welfare_member_amount'      => '100.00',
        'expense_approvals_required' => '1',
        'membership_prefix'          => 'AYU-M',
    ];

    private ?array $cache = null;

    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $name): string
    {
        if ($this->cache === null) {
            try {
                $this->cache = $this->db->pairs('SELECT name, value FROM settings');
            } catch (\PDOException) {
                $this->cache = [];
            }
        }
        return (string) ($this->cache[$name] ?? self::DEFAULTS[$name] ?? '');
    }

    public function set(string $name, string $value, ?int $userId): void
    {
        $this->db->run(
            'INSERT INTO settings (name, value, updated_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)',
            [$name, $value, $userId]
        );
        $this->cache = null;
    }
}
