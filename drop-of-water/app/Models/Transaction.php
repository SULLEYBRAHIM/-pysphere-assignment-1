<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Services\Sequence;

/** The ledger. Rows are added or change status; they are never deleted. */
final class Transaction
{
    public const TYPES = ['contribution' => 'Contribution', 'withdrawal' => 'Withdrawal', 'charge' => 'Charge', 'reversal' => 'Reversal'];
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'reversed' => 'Reversed'];

    private const SELECT = 'SELECT t.*, pm.name AS method_name, u.full_name AS staff_name, au.full_name AS approver_name,
            r.id AS receipt_id, r.receipt_no, m.collector_id, c.coverage_start, c.coverage_end, c.credit_before, c.reallocated_at
        FROM transactions t
        JOIN members m ON m.id = t.member_id
        JOIN users u ON u.id = t.recorded_by
        LEFT JOIN users au ON au.id = t.approved_by
        LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id
        LEFT JOIN receipts r ON r.transaction_id = t.id
        LEFT JOIN contributions c ON c.transaction_id = t.id';

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE t.id=?', [$id]);
    }

    /** Filters: q, type, status, method, from, to, member, recorder, collector. */
    public static function search(array $f, int $page = 1, int $perPage = 25): array
    {
        [$where, $params] = self::where($f);
        $total = (int) Database::value("SELECT COUNT(*) FROM transactions t JOIN members m ON m.id=t.member_id WHERE $where", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $rows = Database::all(self::SELECT . " WHERE $where ORDER BY t.transaction_date DESC, t.id DESC LIMIT " . $perPage . ' OFFSET ' . ($page - 1) * $perPage, $params);
        return compact('rows', 'total', 'pages', 'page');
    }

    public static function where(array $f): array
    {
        $where = ['1=1'];
        $params = [];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(t.reference LIKE ? OR t.member_name LIKE ? OR t.member_no LIKE ? OR t.external_reference LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        foreach (['type' => 't.type', 'status' => 't.status', 'method' => 't.payment_method_id', 'member' => 't.member_id', 'recorder' => 't.recorded_by', 'collector' => 'm.collector_id'] as $key => $column) {
            if (!empty($f[$key])) {
                $where[] = "$column = ?";
                $params[] = $f[$key];
            }
        }
        if (!empty($f['mine'])) { // a collector: assigned members, plus anything they recorded
            $where[] = '(m.collector_id = ? OR t.recorded_by = ?)';
            array_push($params, $f['mine'], $f['mine']);
        }
        if (!empty($f['from'])) {
            $where[] = 't.transaction_date >= ?';
            $params[] = $f['from'] . ' 00:00:00';
        }
        if (!empty($f['to'])) {
            $where[] = 't.transaction_date <= ?';
            $params[] = $f['to'] . ' 23:59:59';
        }
        return [implode(' AND ', $where), $params];
    }

    /** Adds the opposite entry for $original. The caller marks the original 'reversed'. */
    public static function postReversal(array $original, string $reason, array $position = []): int
    {
        $now = Clock::now();
        return Database::insert('transactions', $position + [
            'reference' => Sequence::reference('REV'), 'type' => 'reversal', 'member_id' => $original['member_id'],
            'member_no' => $original['member_no'], 'member_name' => $original['member_name'], 'amount' => $original['amount'],
            'daily_rate' => $original['daily_rate'], 'days_covered' => $original['days_covered'], 'payment_method_id' => $original['payment_method_id'],
            'transaction_date' => $now, 'status' => 'approved', 'recorded_by' => Auth::id(), 'approved_by' => Auth::id(), 'approved_at' => $now,
            'reversal_of' => $original['id'], 'notes' => $reason, 'idempotency_key' => 'reversal:' . $original['id'], 'created_at' => $now,
        ]);
    }
}
