<?php
declare(strict_types=1);

namespace App\Core;

/** The only source of "now". Tests and the demo seeder freeze it. */
final class Clock
{
    private static ?string $frozen = null;

    public static function freeze(?string $dateTime): void
    {
        self::$frozen = $dateTime === null ? null : date('Y-m-d H:i:s', strtotime($dateTime));
    }

    public static function now(): string
    {
        return self::$frozen ?? date('Y-m-d H:i:s');
    }

    public static function today(): string
    {
        return substr(self::now(), 0, 10);
    }

    /** "now" moved by a strtotime expression, e.g. '-15 minutes'. */
    public static function shift(string $expression): string
    {
        return date('Y-m-d H:i:s', strtotime($expression, strtotime(self::now())));
    }
}
