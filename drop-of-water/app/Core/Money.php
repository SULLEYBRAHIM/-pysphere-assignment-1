<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Money is held as whole pesewas (integers) in PHP and DECIMAL in MySQL.
 * Floats never touch an amount, so 0.1 + 0.2 style errors cannot happen.
 */
final class Money
{
    /** "1,250.5" => 125050. Returns null when the text is not a valid amount. */
    public static function parse(string $text): ?int
    {
        $text = str_replace([',', ' '], '', trim($text));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $text)) {
            return null;
        }
        return self::minor($text);
    }

    /** DECIMAL string from MySQL => pesewas. @param string|int|null $decimal */
    public static function minor($decimal): int
    {
        $text = (string) ($decimal ?? '0');
        $negative = $text !== '' && $text[0] === '-';
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-+'), 2), 2, '');
        $value = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        return $negative ? -$value : $value;
    }

    /** Pesewas => "1250.50" for a DECIMAL column. */
    public static function decimal(int $minor): string
    {
        return ($minor < 0 ? '-' : '') . intdiv(abs($minor), 100) . '.' . str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Pesewas => "GH₵1,250.50". */
    public static function format(int $minor): string
    {
        return ($minor < 0 ? '−' : '') . Settings::get('currency_symbol', 'GH₵')
            . number_format(intdiv(abs($minor), 100)) . '.' . str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }
}
