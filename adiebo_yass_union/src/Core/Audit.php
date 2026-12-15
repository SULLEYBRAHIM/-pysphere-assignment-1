<?php
declare(strict_types=1);

namespace Ayu\Core;

final class Audit
{
    public function __construct(private readonly Database $db)
    {
    }

    public function log(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        $this->db->insert('audit_logs', [
            'user_id'     => $userId,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'details'     => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'ip_address'  => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45),
            'user_agent'  => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? (PHP_SAPI === 'cli' ? 'cli' : '')), 0, 255),
        ]);
    }
}
