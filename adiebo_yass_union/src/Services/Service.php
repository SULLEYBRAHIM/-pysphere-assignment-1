<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\App;
use Ayu\Core\Database;
use Ayu\Core\DomainException;
use Ayu\Core\Permissions;

abstract class Service
{
    protected Database $db;

    public function __construct(protected readonly App $app)
    {
        $this->db = $app->db;
    }

    /** Load the acting user and check a permission. Services never trust the caller. */
    protected function actor(int $userId, string $permission): array
    {
        $user = $this->db->one('SELECT id, role, full_name, active FROM users WHERE id = ?', [$userId]);
        if (!$user || !$user['active'] || !Permissions::allows($user['role'], $permission)) {
            throw new DomainException('You are not authorised to perform this action.');
        }
        return $user;
    }

    protected function audit(int $userId, string $action, string $entityType, int $entityId, array $details = []): void
    {
        $this->app->audit->log($userId, $action, $entityType, $entityId, $details);
    }
}
