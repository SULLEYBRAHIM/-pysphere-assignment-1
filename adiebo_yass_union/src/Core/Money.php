<?php
declare(strict_types=1);

namespace Ayu\Core;

/**
 * Money is handled as integer pesewas (1/100 cedi) inside services so sums and
 * comparisons never suffer floating point drift. The database stores DECIMAL(14,2).
 */
final class Money
{
    public const SYMBOL = 'GH₵';

    /** Parse user input such as "1,250.5" into pesewas. Returns null if invalid. */
    public static function parse(string $input): ?int
    {
        $clean = str_replace([',', ' ', self::SYMBOL], '', trim($input));
        if (!preg_match('/^\d{1,12}(\.\d{1,2})?$/', $clean)) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $clean), 2, '0');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    /** Convert a DECIMAL string/number from the database into pesewas. */
    public static function toPesewas(mixed $decimal): int
    {
        if ($decimal === null || $decimal === '') {
            return 0;
        }
        $str = is_string($decimal) ? $decimal : number_format((float) $decimal, 2, '.', '');
        $negative = str_starts_with($str, '-');
        $str = ltrim($str, '-');
        [$whole, $fraction] = array_pad(explode('.', $str), 2, '0');
        $value = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        return $negative ? -$value : $value;
    }

    /** Pesewas to a DECIMAL string for the database. */
    public static function toDecimal(int $pesewas): string
    {
        $sign = $pesewas < 0 ? '-' : '';
        $abs = abs($pesewas);
        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    public static function format(mixed $decimal, bool $symbol = true): string
    {
        $p = self::toPesewas($decimal);
        $text = number_format(abs($p) / 100, 2);
        $text = ($p < 0 ? '-' : '') . $text;
        return $symbol ? self::SYMBOL . ' ' . $text : $text;
    }
}
