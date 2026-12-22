<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Request;

/** Append-only record of who did what. Database triggers block edits and deletes. */
final class Audit
{
    public static function log(string $action, string $description, string $entity = '', ?int $entityId = null, ?array $old = null, ?array $new = null, ?int $userId = null): void
    {
        $encode = static fn (?array $v) => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        Database::insert('audit_logs', [
            'user_id' => $userId ?? Auth::id(), 'action' => $action, 'entity_type' => $entity, 'entity_id' => $entityId,
            'description' => mb_substr($description, 0, 500), 'old_values' => $encode($old), 'new_values' => $encode($new),
            'ip_address' => Request::ip(), 'user_agent' => Request::agent(), 'created_at' => Clock::now(),
        ]);
    }

    /** Only the fields that changed, for a readable before/after. */
    public static function diff(array $before, array $after): array
    {
        $old = $new = [];
        foreach ($after as $key => $value) {
            if ((string) ($before[$key] ?? '') !== (string) ($value ?? '')) {
                $old[$key] = $before[$key] ?? null;
                $new[$key] = $value;
            }
        }
        return [$old, $new];
    }
}
