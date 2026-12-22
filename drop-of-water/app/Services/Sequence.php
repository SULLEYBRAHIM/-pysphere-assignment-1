<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Settings;

/** Human-readable numbers without duplicates. The row lock makes parallel requests wait their turn. */
final class Sequence
{
    private static function next(string $name): int
    {
        Database::run('INSERT INTO sequences (name, value) VALUES (?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)', [$name]);
        return (int) Database::pdo()->lastInsertId();
    }

    /** DOW-2026-0001 */
    public static function memberNo(string $registrationDate): string
    {
        $year = substr($registrationDate, 0, 4);
        return sprintf('DOW-%s-%04d', $year, self::next("member-$year"));
    }

    /** CON-20261221-0001 */
    public static function reference(string $prefix): string
    {
        $day = str_replace('-', '', Clock::today());
        return sprintf('%s-%s-%04d', $prefix, $day, self::next("$prefix-$day"));
    }

    /** RCT-2026-000001 */
    public static function receiptNo(): string
    {
        $year = substr(Clock::today(), 0, 4);
        return sprintf('%s-%s-%06d', Settings::get('receipt_prefix', 'RCT'), $year, self::next("receipt-$year"));
    }
}
