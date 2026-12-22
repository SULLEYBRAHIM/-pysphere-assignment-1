<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Calendar arithmetic on 'YYYY-MM-DD' strings. Works in UTC so a day is always
 * exactly 86,400 seconds, and string comparison is date comparison.
 */
final class Dates
{
    public static function add(string $date, int $days): string
    {
        return gmdate('Y-m-d', self::stamp($date) + $days * 86400);
    }

    /** Whole days from $a to $b (negative when $b is earlier). */
    public static function diff(string $a, string $b): int
    {
        return (int) ((self::stamp($b) - self::stamp($a)) / 86400);
    }

    /** ISO weekday: 1 = Monday ... 7 = Sunday. */
    public static function weekday(string $date): int
    {
        return (int) gmdate('N', self::stamp($date));
    }

    /**
     * Same day N months later, held to the month's last day:
     * 31 January + 1 month = 28 (or 29) February, never 3 March.
     */
    public static function addMonths(string $date, int $months): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        $index = $year * 12 + ($month - 1) + $months;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;
        $last = (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year));
        return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last));
    }

    public static function valid(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1
            && (int) $m[1] >= 1900 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function stamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }
}
