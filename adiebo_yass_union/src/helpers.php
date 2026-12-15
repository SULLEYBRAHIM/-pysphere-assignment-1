<?php
declare(strict_types=1);

use Ayu\Core\Csrf;
use Ayu\Core\Money;

/** Escape for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build an application URL relative to public/index.php. */
function url(string $route = 'dashboard', array $params = []): string
{
    $query = $route === '' ? $params : ['r' => $route] + $params;
    $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
    return 'index.php' . ($query ? '?' . str_replace('%2F', '/', http_build_query($query)) : '');
}

/** CSRF token plus the page to return to if the submission fails validation. */
function csrf_field(): string
{
    $back = 'index.php' . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">'
        . '<input type="hidden" name="_back" value="' . e($back) . '">';
}

function money(mixed $amount, bool $symbol = true): string
{
    return Money::format($amount, $symbol);
}

function fmt_date(?string $value, string $format = 'd M Y'): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? e($value) : date($format, $ts);
}

function fmt_datetime(?string $value): string
{
    return fmt_date($value, 'd M Y, H:i');
}

/** Previously submitted form value after a validation failure. */
function old(string $key, mixed $default = ''): string
{
    $old = $_SESSION['_old'] ?? [];
    return (string) ($old[$key] ?? $default);
}

function selected(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

function status_badge(string $status): string
{
    $map = [
        'active' => 'ok', 'confirmed' => 'ok', 'approved' => 'ok', 'paid' => 'ok', 'present' => 'ok',
        'held' => 'ok', 'matched' => 'ok', 'good' => 'ok', 'open' => 'info',
        'pending' => 'warn', 'scheduled' => 'info', 'excused' => 'info', 'fair' => 'warn',
        'rejected' => 'bad', 'reversed' => 'bad', 'inactive' => 'muted', 'closed' => 'muted',
        'cancelled' => 'muted', 'absent' => 'bad', 'waived' => 'muted', 'deceased' => 'muted',
        'unmatched' => 'warn', 'balanced' => 'ok', 'unbalanced' => 'bad', 'poor' => 'bad', 'disposed' => 'muted', 'locked' => 'bad',
    ];
    $class = $map[$status] ?? 'muted';
    return '<span class="badge badge-' . $class . '">' . e(ucfirst(str_replace('_', ' ', $status))) . '</span>';
}

function role_label(string $role): string
{
    return \Ayu\Core\Permissions::ROLES[$role] ?? ucfirst($role);
}

/** Amount in words for receipts, e.g. "One thousand two hundred Ghana cedis and fifty pesewas". */
function amount_in_words(mixed $decimal): string
{
    $p = Money::toPesewas($decimal);
    $cedis = intdiv(abs($p), 100);
    $pesewas = abs($p) % 100;
    $text = ucfirst(number_words($cedis)) . ' Ghana cedi' . ($cedis === 1 ? '' : 's');
    if ($pesewas) {
        $text .= ' and ' . number_words($pesewas) . ' pesewa' . ($pesewas === 1 ? '' : 's');
    }
    return $text . ' only';
}

function number_words(int $n): string
{
    $ones = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    if ($n < 20) {
        return $ones[$n];
    }
    if ($n < 100) {
        return $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $ones[$n % 10] : '');
    }
    if ($n < 1000) {
        return $ones[intdiv($n, 100)] . ' hundred' . ($n % 100 ? ' and ' . number_words($n % 100) : '');
    }
    foreach ([1_000_000_000 => 'billion', 1_000_000 => 'million', 1000 => 'thousand'] as $unit => $word) {
        if ($n >= $unit) {
            $rest = $n % $unit;
            return number_words(intdiv($n, $unit)) . " $word" . ($rest ? ($rest < 100 ? ' and ' : ' ') . number_words($rest) : '');
        }
    }
    return (string) $n;
}
