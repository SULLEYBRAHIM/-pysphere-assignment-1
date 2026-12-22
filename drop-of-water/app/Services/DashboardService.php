<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;
use App\Models\Member;

/** Figures and chart series for the staff dashboard. Collectors see their own members only. */
final class DashboardService
{
    public static function data(): array
    {
        [$scope, $p] = Member::scope();
        $today = Clock::today();
        $tomorrow = Dates::add($today, 1);
        $week = StatementService::range('weekly', $today);
        $month = StatementService::range('monthly', $today);
        $year = StatementService::range('yearly', $today);

        $members = Database::one("SELECT COUNT(*) AS total, SUM(m.status='Active') AS active,
                SUM(m.status='Active' AND a.covered_until=?) AS expiring_today, SUM(m.status='Active' AND a.next_payment_date=?) AS due_tomorrow,
                SUM(m.status='Active' AND a.next_payment_date<?) AS overdue, SUM(m.status='Active' AND a.next_payment_date=?) AS due_today,
                SUM(m.status='Active' AND a.covered_until>?) AS advance,
                SUM(a.balance) AS balance, SUM(a.total_deposits) AS deposits, SUM(a.total_withdrawals) AS withdrawals
            FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE $scope", array_merge([$today, $tomorrow, $today, $today, $today], $p));
        $reserved = Database::value("SELECT SUM(w.amount) FROM withdrawal_requests w JOIN members m ON m.id=w.member_id WHERE w.status='approved' AND $scope", $p);

        $collected = static fn (string $from, string $to) => Money::minor(Database::value(
            "SELECT SUM(t.amount) FROM transactions t JOIN members m ON m.id=t.member_id WHERE t.type='contribution' AND t.status='approved' AND t.transaction_date BETWEEN ? AND ? AND $scope", array_merge(["$from 00:00:00", "$to 23:59:59"], $p)));

        $late = array_map('intval', Database::column("SELECT m.id FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.status='Active' AND a.next_payment_date<? AND $scope", array_merge([$today], $p)));
        $owed = MemberLedger::outstanding($late);

        // Expected today = today's rate for every active member whose account has started.
        $started = array_map('intval', Database::column("SELECT m.id FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.status='Active' AND a.contribution_start_date<=? AND $scope", array_merge([$today], $p)));
        $paidToday = array_flip(Database::column("SELECT d.member_id FROM daily_contribution_records d JOIN members m ON m.id=d.member_id WHERE d.contribution_date=? AND d.status='paid' AND $scope", array_merge([$today], $p)));
        $due = $covered = 0;
        foreach (MemberLedger::calendars($started) as $id => $calendar) {
            if ($calendar->isDue($today)) {
                $due++;
                $covered += isset($paidToday[$id]) ? 1 : 0;
            }
        }

        return [
            'members' => $members, 'reserved' => Money::minor($reserved),
            'today' => $collected($today, $today), 'yesterday' => $collected(Dates::add($today, -1), Dates::add($today, -1)),
            'week' => $collected(...$week), 'month' => $collected(...$month), 'year' => $collected(...$year),
            'outstanding' => array_sum(array_column($owed, 'amount')), 'outstanding_days' => array_sum(array_column($owed, 'days')),
            'due_count' => $due, 'covered_count' => $covered,
            'charts' => self::charts($scope, $p, $members),
            'recent' => Database::all("SELECT t.*, pm.name AS method_name FROM transactions t JOIN members m ON m.id=t.member_id LEFT JOIN payment_methods pm ON pm.id=t.payment_method_id WHERE $scope ORDER BY t.transaction_date DESC, t.id DESC LIMIT 7", $p),
            'expiring' => Database::all("SELECT m.id, m.member_no, m.full_name, m.photo, m.phone, a.covered_until, a.next_payment_date FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.status='Active' AND a.covered_until IN (?,?) AND $scope ORDER BY a.covered_until, m.full_name LIMIT 7", array_merge([$today, $tomorrow], $p)),
            'pending_tx' => (int) Database::value("SELECT COUNT(*) FROM transactions t JOIN members m ON m.id=t.member_id WHERE t.status='pending' AND $scope", $p),
            'pending_wd' => (int) Database::value("SELECT COUNT(*) FROM withdrawal_requests w JOIN members m ON m.id=w.member_id WHERE w.status='pending' AND $scope", $p),
        ];
    }

    private static function charts(string $scope, array $p, array $members): array
    {
        $today = Clock::today();
        // Daily collections, last 30 days, with empty days shown as zero.
        $from = Dates::add($today, -29);
        $daily = Database::pairs("SELECT DATE(t.transaction_date), SUM(t.amount) FROM transactions t JOIN members m ON m.id=t.member_id WHERE t.type='contribution' AND t.status='approved' AND t.transaction_date>=? AND $scope GROUP BY 1", array_merge(["$from 00:00:00"], $p));
        $days = $dayTotals = [];
        for ($d = $from; $d <= $today; $d = Dates::add($d, 1)) {
            $days[] = fdate($d, 'j M');
            $dayTotals[] = (float) ($daily[$d] ?? 0);
        }
        // The last 12 months for the other series.
        $firstMonth = Dates::addMonths(substr($today, 0, 8) . '01', -11);
        $byMonth = static fn (string $sql) => Database::pairs($sql, array_merge([$firstMonth], $p));
        $in = $byMonth("SELECT DATE_FORMAT(t.transaction_date,'%Y-%m'), SUM(t.amount) FROM transactions t JOIN members m ON m.id=t.member_id WHERE t.type='contribution' AND t.status='approved' AND t.transaction_date>=? AND $scope GROUP BY 1");
        $out = $byMonth("SELECT DATE_FORMAT(t.transaction_date,'%Y-%m'), SUM(t.amount) FROM transactions t JOIN members m ON m.id=t.member_id WHERE t.type='withdrawal' AND t.status='approved' AND t.transaction_date>=? AND $scope GROUP BY 1");
        $joined = $byMonth("SELECT DATE_FORMAT(m.registration_date,'%Y-%m'), COUNT(*) FROM members m WHERE m.registration_date>=? AND $scope GROUP BY 1");
        $running = (int) Database::value("SELECT COUNT(*) FROM members m WHERE m.registration_date<? AND $scope", array_merge([$firstMonth], $p));
        $months = $contributions = $withdrawals = $growth = [];
        for ($i = 0; $i < 12; $i++) {
            $month = substr(Dates::addMonths($firstMonth, $i), 0, 7);
            $months[] = fdate("$month-01", 'M Y');
            $contributions[] = (float) ($in[$month] ?? 0);
            $withdrawals[] = (float) ($out[$month] ?? 0);
            $growth[] = $running += (int) ($joined[$month] ?? 0);
        }
        return [
            'daily'   => ['labels' => $days, 'series' => [['name' => 'Collected', 'data' => $dayTotals]]],
            'monthly' => ['labels' => $months, 'series' => [['name' => 'Contributions', 'data' => $contributions]]],
            'growth'  => ['labels' => $months, 'series' => [['name' => 'Registered members', 'data' => $growth]]],
            'flow'    => ['labels' => $months, 'series' => [['name' => 'Contributions', 'data' => $contributions], ['name' => 'Withdrawals', 'data' => $withdrawals]]],
            'standing' => ['labels' => ['Paid in advance', 'Paid, expires today', 'Due today', 'Overdue'], 'series' => [['name' => 'Members', 'data' => array_map('intval', [$members['advance'], $members['expiring_today'], $members['due_today'], $members['overdue']])]]],
        ];
    }
}
