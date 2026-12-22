<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;
use App\Core\Settings;

/** Decides who gets which reminder today. Safe to run any number of times a day. */
final class ReminderService
{
    /** @return array<string,int> event => messages queued */
    public static function run(bool $ignoreTime = false): array
    {
        $counts = ['expiring_tomorrow' => 0, 'expiring_today' => 0, 'payment_due' => 0, 'overdue' => 0];
        if (!$ignoreTime && substr(Clock::now(), 11, 5) < Settings::get('reminder_time', '07:00')) {
            return $counts; // too early in the morning to message anyone
        }
        $today = Clock::today();

        // Before, on and after expiry. The dedupe key holds the date the reminder is
        // about, so a member who pays (and gets a new expiry) starts a fresh cycle.
        $simple = [
            'expiring_tomorrow' => ['remind_day_before', 'covered_until', Dates::add($today, 1)],
            'expiring_today'    => ['remind_expiry_day', 'covered_until', $today],
            'payment_due'       => ['remind_due_day', 'next_payment_date', $today],
        ];
        foreach ($simple as $event => [$setting, $column, $date]) {
            if (!Settings::on($setting)) {
                continue;
            }
            $sql = "SELECT a.member_id FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE m.status='Active' AND a.$column=?";
            foreach (Database::column($sql, [$date]) as $id) {
                $counts[$event] += NotificationService::member((int) $id, $event, ['daily_amount' => Money::format(MemberLedger::calendar((int) $id)->rateOn($date))], "$event:$id:$date", '/my/contributions');
            }
        }

        if (Settings::on('remind_overdue')) {
            $repeat = Settings::int('overdue_repeat_days', 3);
            $max = max(1, Settings::int('overdue_max_reminders', 5));
            $late = array_map('intval', Database::column("SELECT a.member_id FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE m.status='Active' AND a.next_payment_date<?", [$today]));
            foreach (MemberLedger::outstanding($late) as $id => $owed) {
                if ($owed['days'] === 0) {
                    continue;
                }
                // Number 0 on the first overdue day, then one per $repeat days. A run missed
                // while the computer was off is caught up on the next run.
                $elapsed = Dates::diff($owed['since'], $today) - 1;
                $number = $repeat > 0 ? intdiv($elapsed, $repeat) : 0;
                if ($number >= $max) {
                    continue;
                }
                $counts['overdue'] += NotificationService::member($id, 'overdue', [
                    'outstanding_days' => (string) $owed['days'], 'outstanding_amount' => Money::format($owed['amount']),
                ], "overdue:$id:{$owed['since']}:$number", '/my/contributions');
            }
        }
        return $counts;
    }
}
