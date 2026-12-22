<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Dates;
use App\Core\RuleException;

/**
 * The contribution calculation engine. Pure functions over integers (pesewas)
 * and 'YYYY-MM-DD' strings; no database, no clock.
 *
 *   days covered     = floor(available / daily rate)      [when the rate is constant]
 *   remaining credit = available - cost of the full days
 *   expiry date      = last covered day
 *   next payment     = first unpaid day after it
 *
 * Money is laid down one day at a time from the oldest unpaid day. That one
 * rule gives advance payments (the next unpaid day is after the expiry date),
 * arrears first (the oldest unpaid day is in the past), and correct results
 * when the daily rate changes part-way through a payment.
 */
final class CoverageEngine
{
    /** Ten years. A longer payment is almost certainly a typing mistake. */
    public const MAX_DAYS = 3660;

    /**
     * @param int                 $amount pesewas paid now
     * @param int                 $credit unapplied pesewas from earlier payments
     * @param string              $start  first contribution day of the account
     * @param array<string,mixed> $paid   dates already paid, as keys
     * @return array{days:array<string,int>,credit:int} date => rate used, and what is left over
     */
    public static function allocate(int $amount, int $credit, string $start, array $paid, ContributionCalendar $calendar, ?string $asOf = null): array
    {
        $available = $amount + $credit;
        $days = [];
        $date = self::nextUnpaid($start, $paid, $calendar);
        while ($date !== null) {
            $rate = $calendar->rateOn($date, $asOf);
            if ($available < $rate) {
                break; // a part-day stays as credit
            }
            $available -= $rate;
            $days[$date] = $rate;
            if (count($days) > self::MAX_DAYS) {
                throw new RuleException('This payment covers more than ten years. Check the amount.');
            }
            $date = self::nextUnpaid(Dates::add($date, 1), $paid, $calendar);
        }
        return ['days' => $days, 'credit' => $available];
    }

    /** First day on or after $from that is due and not paid; null if none within reach (inactive account). */
    public static function nextUnpaid(string $from, array $paid, ContributionCalendar $calendar): ?string
    {
        $date = $from;
        $misses = 0;
        while ($misses < 800) {          // paid days do not count as misses
            if (isset($paid[$date])) {
                $misses = 0;
            } elseif ($calendar->isDue($date)) {
                return $date;
            } else {
                $misses++;
            }
            $date = Dates::add($date, 1);
        }
        return null;
    }

    /**
     * Where the account stands: expiry date and next payment date.
     * Expiry is the last paid day before the first unpaid one.
     *
     * @return array{expiry:?string,next:?string}
     */
    public static function position(string $start, array $paid, ContributionCalendar $calendar): array
    {
        $next = self::nextUnpaid($start, $paid, $calendar);
        $expiry = null;
        foreach ($paid as $date => $_) {
            $date = (string) $date;
            if (($next === null || $date < $next) && ($expiry === null || $date > $expiry)) {
                $expiry = $date;
            }
        }
        return ['expiry' => $expiry, 'next' => $next];
    }

    /**
     * Unpaid days before $today. Today itself is "due", not yet missed.
     *
     * @return array<string,int> date => amount owed
     */
    public static function missedDays(?string $next, string $today, array $paid, ContributionCalendar $calendar): array
    {
        $missed = [];
        for ($date = $next; $date !== null && $date < $today; $date = Dates::add($date, 1)) {
            if (!isset($paid[$date]) && $calendar->isDue($date)) {
                $missed[$date] = $calendar->rateOn($date);
            }
        }
        return $missed;
    }

    /** Cost of every unpaid due day from $from through $to. */
    public static function costThrough(string $from, string $to, array $paid, ContributionCalendar $calendar): int
    {
        $cost = 0;
        for ($date = $from; $date <= $to; $date = Dates::add($date, 1)) {
            if (!isset($paid[$date]) && $calendar->isDue($date)) {
                $cost += $calendar->rateOn($date);
            }
        }
        return $cost;
    }

    /** Last calendar day of a period that starts on $from. */
    public static function periodEnd(string $from, string $type, int $quantity): string
    {
        switch ($type) {
            case 'weeks':
                return Dates::add($from, 7 * $quantity - 1);
            case 'months':
                return Dates::add(Dates::addMonths($from, $quantity), -1);
            default:
                throw new \InvalidArgumentException("Unknown period: $type");
        }
    }

    /** Cost of the next $count unpaid due days. */
    public static function costOfDays(string $start, int $count, array $paid, ContributionCalendar $calendar): int
    {
        $cost = 0;
        $date = self::nextUnpaid($start, $paid, $calendar);
        while ($count > 0 && $date !== null) {
            $cost += $calendar->rateOn($date);
            $date = self::nextUnpaid(Dates::add($date, 1), $paid, $calendar);
            $count--;
        }
        return $cost;
    }
}
