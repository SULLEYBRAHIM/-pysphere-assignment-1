<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/** Loads the histories the engine needs, and keeps each account's cached position right. */
final class MemberLedger
{
    private static ?array $policy = null;

    /** Policies and holidays are shared by every member; load them once. */
    private static function policy(): array
    {
        return self::$policy ??= [
            array_map(static fn ($r) => [
                'from' => $r['effective_from'],
                'days' => array_map('intval', explode(',', $r['working_days'])),
                'holidays' => (bool) $r['count_holidays'],
            ], Database::all('SELECT * FROM contribution_policies ORDER BY effective_from, id')),
            Database::column('SELECT holiday_date FROM public_holidays'),
        ];
    }

    public static function forgetPolicy(): void
    {
        self::$policy = null;
    }

    public static function calendar(int $memberId): ContributionCalendar
    {
        return self::calendars([$memberId])[$memberId];
    }

    /** @param int[] $ids @return array<int,ContributionCalendar> */
    public static function calendars(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marks = Database::marks($ids);
        $rates = $statuses = array_fill_keys($ids, []);
        foreach (Database::all("SELECT * FROM member_plan_history WHERE member_id IN ($marks) ORDER BY effective_from, id", $ids) as $r) {
            $rates[$r['member_id']][] = ['from' => $r['effective_from'], 'amount' => Money::minor($r['daily_amount']), 'created' => $r['created_at'], 'superseded' => $r['superseded_at']];
        }
        foreach (Database::all("SELECT * FROM member_status_history WHERE member_id IN ($marks) ORDER BY effective_from, id", $ids) as $r) {
            $statuses[$r['member_id']][] = ['from' => $r['effective_from'], 'active' => $r['status'] === 'Active'];
        }
        [$policies, $holidays] = self::policy();
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = new ContributionCalendar($rates[$id], $statuses[$id], $policies, $holidays);
        }
        return $result;
    }

    /** @return array<string,int> paid date => position (dates are the keys) */
    public static function paidDates(int $memberId): array
    {
        return array_flip(Database::column("SELECT contribution_date FROM daily_contribution_records WHERE member_id=? AND status='paid' ORDER BY contribution_date", [$memberId]));
    }

    /** Recomputes expiry and next payment date from the daily records. Call inside a transaction. */
    public static function refresh(int $memberId): array
    {
        $account = Database::one('SELECT * FROM member_accounts WHERE member_id=? FOR UPDATE', [$memberId]);
        $position = ['expiry' => null, 'next' => null];
        if ($account['contribution_start_date'] !== null) {
            $position = CoverageEngine::position($account['contribution_start_date'], self::paidDates($memberId), self::calendar($memberId));
        }
        Database::update('member_accounts', [
            'covered_until' => $position['expiry'], 'next_payment_date' => $position['next'], 'updated_at' => Clock::now(),
        ], 'member_id=?', [$memberId]);
        return $position;
    }

    public static function refreshAll(): void
    {
        self::forgetPolicy();
        foreach (Database::column('SELECT member_id FROM member_accounts WHERE contribution_start_date IS NOT NULL ORDER BY member_id') as $id) {
            self::refresh((int) $id);
        }
    }

    /**
     * Overdue days and amounts for many members in a handful of queries.
     *
     * @param int[] $ids
     * @return array<int,array{days:int,amount:int,since:?string,dates:array<string,int>}>
     */
    public static function outstanding(array $ids): array
    {
        $today = Clock::today();
        $result = array_fill_keys($ids, ['days' => 0, 'amount' => 0, 'since' => null, 'dates' => []]);
        if (!$ids) {
            return $result;
        }
        $late = Database::pairs('SELECT member_id, next_payment_date FROM member_accounts WHERE next_payment_date < ? AND member_id IN (' . Database::marks($ids) . ')', array_merge([$today], $ids));
        if (!$late) {
            return $result;
        }
        $lateIds = array_keys($late);
        // Only paid days after a gap matter here; normally there are none.
        $paid = array_fill_keys($lateIds, []);
        $sql = "SELECT d.member_id, d.contribution_date FROM daily_contribution_records d JOIN member_accounts a ON a.member_id=d.member_id
                 WHERE d.status='paid' AND d.contribution_date > a.next_payment_date AND d.contribution_date < ? AND d.member_id IN (" . Database::marks($lateIds) . ')';
        foreach (Database::all($sql, array_merge([$today], $lateIds)) as $row) {
            $paid[$row['member_id']][$row['contribution_date']] = true;
        }
        foreach (self::calendars($lateIds) as $id => $calendar) {
            $dates = CoverageEngine::missedDays($late[$id], $today, $paid[$id], $calendar);
            $result[$id] = ['days' => count($dates), 'amount' => array_sum($dates), 'since' => $late[$id], 'dates' => $dates];
        }
        return $result;
    }
}
