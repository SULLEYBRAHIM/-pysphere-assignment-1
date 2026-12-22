<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\HttpException;

final class Member
{
    public const STATUSES = ['Active' => 'Active', 'Suspended' => 'Suspended', 'Closed' => 'Closed', 'Archived' => 'Archived'];

    private const SELECT = 'SELECT m.*, a.total_deposits, a.total_withdrawals, a.total_charges, a.balance, a.unapplied_credit, a.start_mode,
            a.contribution_start_date, a.covered_until, a.next_payment_date, a.last_payment_at, c.full_name AS collector_name,
            u.username AS portal_username, u.status AS portal_status, u.last_login_at AS portal_last_login
        FROM members m JOIN member_accounts a ON a.member_id = m.id
        LEFT JOIN users c ON c.id = m.collector_id
        LEFT JOIN users u ON u.id = m.user_id';

    public static function find(int $id): ?array
    {
        return Database::one(self::SELECT . ' WHERE m.id=?', [$id]);
    }

    /** Loads a member the signed-in person may see: any, own, or assigned. */
    public static function visible(int $id): array
    {
        $member = self::find($id);
        $user = Auth::user();
        $allowed = $member && (
            Auth::isMember() ? (int) $user['member_id'] === $id
                : (Auth::can('members.view_all') || (Auth::can('members.view') && (int) $member['collector_id'] === Auth::id()))
        );
        if (!$allowed) {
            // Same answer for "missing" and "not yours", so IDs cannot be probed.
            throw new HttpException(404, 'Member not found.');
        }
        return $member;
    }

    /** SQL that limits lists to assigned members when the user cannot see everyone. */
    public static function scope(): array
    {
        return Auth::can('members.view_all') ? ['1=1', []] : ['m.collector_id = ?', [Auth::id()]];
    }

    /** Filters: q, status, collector, position (advance|expires_today|due_tomorrow|due_today|overdue|not_started). */
    public static function search(array $f, int $page = 1, int $perPage = 20): array
    {
        [$scope, $params] = self::scope();
        $where = [$scope];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $phone = '%' . addcslashes(ltrim(preg_replace('/\D/', '', $f['q']), '0'), '%_\\') . '%';
            $where[] = '(m.full_name LIKE ? OR m.member_no LIKE ?' . (strlen($phone) > 4 ? ' OR m.phone LIKE ?' : '') . ')';
            array_push($params, $like, $like);
            if (strlen($phone) > 4) {
                $params[] = $phone;
            }
        }
        if (!empty($f['status'])) {
            $where[] = 'm.status = ?';
            $params[] = $f['status'];
        } else {
            $where[] = "m.status <> 'Archived'";
        }
        if (!empty($f['collector'])) {
            $where[] = 'm.collector_id = ?';
            $params[] = $f['collector'];
        }
        $today = Clock::today();
        $positions = [
            'advance' => ['a.covered_until > ?', $today], 'expires_today' => ['a.covered_until = ?', $today],
            'due_tomorrow' => ['a.next_payment_date = ?', Dates::add($today, 1)], 'due_today' => ['a.next_payment_date = ?', $today],
            'overdue' => ['a.next_payment_date < ?', $today],
        ];
        if (isset($positions[$f['position'] ?? ''])) {
            [$condition, $value] = $positions[$f['position']];
            $where[] = "m.status = 'Active' AND $condition";
            $params[] = $value;
        } elseif (($f['position'] ?? '') === 'not_started') {
            $where[] = "m.status = 'Active' AND a.contribution_start_date IS NULL";
        }
        $sql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE $sql", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $rows = Database::all(self::SELECT . " WHERE $sql ORDER BY m.full_name, m.id LIMIT $perPage OFFSET " . ($page - 1) * $perPage, $params);
        return compact('rows', 'total', 'pages', 'page');
    }

    /** One word for where the account stands today. */
    public static function position(array $m): array
    {
        $today = Clock::today();
        if ($m['status'] !== 'Active') {
            return ['plain', $m['status']];
        }
        if ($m['next_payment_date'] !== null && $m['next_payment_date'] < $today) {
            return ['overdue', 'Overdue'];
        }
        if ($m['next_payment_date'] === $today) {
            return ['due', 'Due today'];
        }
        if ($m['covered_until'] === $today) {
            return ['expires', 'Expires today'];
        }
        if ($m['covered_until'] !== null && $m['covered_until'] > $today) {
            return ['advance', 'Paid in advance'];
        }
        if ($m['covered_until'] !== null) {
            return ['paid', 'Up to date'];
        }
        return ['plain', 'Not started'];
    }

    public static function statusHistory(int $id): array
    {
        return Database::all('SELECT h.*, u.full_name AS staff FROM member_status_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.member_id=? ORDER BY h.id DESC', [$id]);
    }

    public static function planHistory(int $id): array
    {
        return Database::all('SELECT h.*, p.name AS plan_name, u.full_name AS staff FROM member_plan_history h LEFT JOIN contribution_plans p ON p.id=h.plan_id LEFT JOIN users u ON u.id=h.changed_by WHERE h.member_id=? ORDER BY h.effective_from DESC, h.id DESC', [$id]);
    }
}
