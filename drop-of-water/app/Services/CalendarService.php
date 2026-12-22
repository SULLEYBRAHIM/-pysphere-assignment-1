<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;

/** Colours for the contribution calendar. */
final class CalendarService
{
    public const LEGEND = [
        'paid' => 'Paid', 'advance' => 'Paid in advance', 'expires' => 'Expires today', 'overdue' => 'Overdue', 'due' => 'Due today', 'none' => 'Future or inactive',
    ];

    private static function status(string $date, bool $paid, ?string $start, ?string $expiry, ContributionCalendar $calendar): string
    {
        $today = Clock::today();
        if ($paid) {
            if ($date === $today && $expiry === $today) {
                return 'expires';
            }
            return $date > $today ? 'advance' : 'paid';
        }
        if ($start === null || $date < $start || $date > $today || !$calendar->isDue($date)) {
            return 'none';
        }
        return $date === $today ? 'due' : 'overdue';
    }

    /** One member, one month: date => status. */
    public static function month(array $member, string $month): array
    {
        $first = "$month-01";
        $last = Dates::add(Dates::addMonths($first, 1), -1);
        $id = (int) $member['id'];
        $paid = array_flip(Database::column("SELECT contribution_date FROM daily_contribution_records WHERE member_id=? AND status='paid' AND contribution_date BETWEEN ? AND ?", [$id, $first, $last]));
        $calendar = MemberLedger::calendar($id);
        $days = [];
        for ($d = $first; $d <= $last; $d = Dates::add($d, 1)) {
            $days[$d] = self::status($d, isset($paid[$d]), $member['contribution_start_date'], $member['covered_until'], $calendar);
        }
        return $days;
    }

    /** Several members against the days of a month. */
    public static function board(array $members, string $month): array
    {
        $ids = array_map(static fn ($m) => (int) $m['id'], $members);
        if (!$ids) {
            return [];
        }
        $first = "$month-01";
        $last = Dates::add(Dates::addMonths($first, 1), -1);
        $paid = [];
        foreach (Database::all("SELECT member_id, contribution_date FROM daily_contribution_records WHERE status='paid' AND contribution_date BETWEEN ? AND ? AND member_id IN (" . Database::marks($ids) . ')', array_merge([$first, $last], $ids)) as $row) {
            $paid[$row['member_id']][$row['contribution_date']] = true;
        }
        $calendars = MemberLedger::calendars($ids);
        $board = [];
        foreach ($members as $member) {
            for ($d = $first; $d <= $last; $d = Dates::add($d, 1)) {
                $board[$member['id']][$d] = self::status($d, isset($paid[$member['id']][$d]), $member['contribution_start_date'], $member['covered_until'], $calendars[$member['id']]);
            }
        }
        return $board;
    }

    /** What the pop-up shows for one day. */
    public static function day(array $member, string $date): array
    {
        $id = (int) $member['id'];
        $record = Database::one("SELECT d.*, t.id AS transaction_id, t.reference, t.transaction_date, t.amount AS payment, pm.name AS method, u.full_name AS staff, r.id AS receipt_id
            FROM daily_contribution_records d JOIN contributions c ON c.id=d.contribution_id JOIN transactions t ON t.id=c.transaction_id JOIN users u ON u.id=t.recorded_by
            LEFT JOIN payment_methods pm ON pm.id=t.payment_method_id LEFT JOIN receipts r ON r.transaction_id=t.id WHERE d.member_id=? AND d.contribution_date=? AND d.status='paid'", [$id, $date]);
        $calendar = MemberLedger::calendar($id);
        $status = self::status($date, $record !== null, $member['contribution_start_date'], $member['covered_until'], $calendar);
        $lines = ['Status' => self::LEGEND[$status]];
        if ($record) {
            $lines += ['Amount for the day' => money($record['amount']), 'Paid on' => fdatetime($record['transaction_date']), 'Payment' => money($record['payment']) . ' by ' . $record['method'], 'Reference' => $record['reference'], 'Recorded by' => $record['staff']];
        } elseif ($status === 'overdue' || $status === 'due') {
            $lines['Amount expected'] = Money::format($calendar->rateOn($date));
        } elseif ($member['contribution_start_date'] === null || $date < $member['contribution_start_date']) {
            $lines['Note'] = 'Before contributions started';
        } elseif (!$calendar->activeOn($date)) {
            $lines['Note'] = 'The account was not active';
        } elseif (!$calendar->countsOn($date)) {
            $lines['Note'] = 'Not a contribution day';
        } else {
            $lines['Expected on the day'] = Money::format($calendar->rateOn($date));
        }
        return ['title' => fdate($date, 'l, j F Y'), 'status' => $status, 'lines' => $lines, 'receipt' => $record['receipt_id'] ?? null];
    }

    /** Clean "YYYY-MM" from a query string. */
    public static function cleanMonth(string $month): string
    {
        return Dates::valid("$month-01") ? $month : substr(Clock::today(), 0, 7);
    }
}
