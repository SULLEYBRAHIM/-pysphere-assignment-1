<?php
// Formatting, money arithmetic and request helpers.

/** An error whose message is safe to show to the person at the till. */
class UserError extends RuntimeException {}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/**
 * Money is integer cents everywhere in PHP; DECIMAL strings only at the DB edge.
 * Accepts "12", "12.5", "12.50". Anything else is rejected, not guessed at.
 */
function cents($v): int
{
    $s = trim((string)$v);
    if ($s === '') return 0;
    if (!preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,2}))?$/', $s, $m)) {
        throw new UserError("\"$s\" is not a valid amount. Use digits with up to 2 decimals.");
    }
    $c = (int)$m[2] * 100 + (int)str_pad($m[3] ?? '', 2, '0');
    return $m[1] === '-' ? -$c : $c;
}

function dec(int $cents): string
{
    return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string)(abs($cents) % 100), 2, '0', STR_PAD_LEFT);
}

/** $decimal is a DB DECIMAL value or numeric string. */
function money($decimal): string
{
    $n = (float)$decimal;
    return ($n < 0 ? '-' : '') . setting('currency') . number_format(abs($n), 2);
}

/** Half-up division of non-negative integers. pos.js has the same function. */
function div_round(int $a, int $b): int { return $b === 0 ? 0 : intdiv(2 * $a + $b, 2 * $b); }

function post(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function get(string $k, string $default = ''): string
{
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Whole number in range, or a UserError naming the field. */
function whole($v, string $label, int $min = 0, int $max = 1000000): int
{
    $n = filter_var(is_scalar($v) ? trim((string)$v) : '', FILTER_VALIDATE_INT);
    if ($n === false || $n < $min || $n > $max) {
        throw new UserError("$label must be a whole number from $min to " . number_format($max) . '.');
    }
    return $n;
}

function required(string $v, string $label, int $max = 150): string
{
    if ($v === '') throw new UserError("$label is required.");
    return limited($v, $label, $max);
}

function limited(string $v, string $label, int $max): string
{
    if (mb_strlen($v) > $max) throw new UserError("$label is too long (limit $max characters).");
    return $v;
}

function valid_date(string $v): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d !== false && $d->format('Y-m-d') === $v;
}

function date_or(string $v, string $default): string { return valid_date($v) ? $v : $default; }

function redirect(string $to): void { header('Location: ' . $to); exit; }

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }

/** Placeholder list for IN (...). */
function marks(array $a): string { return implode(',', array_fill(0, count($a), '?')); }

function med_label(array $m): string
{
    return trim($m['name'] . ' ' . $m['strength'] . ' ' . $m['form']);
}

/**
 * Transaction ID: TXN-20261222-000017-42. Date, running number, then two check
 * digits (ISO 7064 mod 97), so a mistyped ID is caught instead of finding
 * someone else's receipt. upgrade_2.sql has the same formula.
 */
function txn_no(string $prefix, int $id, string $createdAt): string
{
    $date = date('Ymd', strtotime($createdAt));
    $num = str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    return "$prefix-$date-$num-" . str_pad((string)(98 - (int)($date . $num . '00') % 97), 2, '0', STR_PAD_LEFT);
}

/** True for a well-formed TXN- or RFD- ID whose check digits are right. */
function txn_valid(string $no): bool
{
    return (bool)preg_match('/^(TXN|RFD)-(\d{8})-(\d{6,10})-(\d{2})$/', $no, $m) && (int)($m[2] . $m[3] . $m[4]) % 97 === 1;
}

/** Sends rows as CSV. Cells starting with =,+,-,@ are quoted so Excel won't run them. */
function send_csv(string $file, array $head, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $head, ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_map(function ($c) {
            $c = (string)$c;
            return !is_numeric($c) && preg_match('/^[=+\-@\t\r]/', $c) ? "'" . $c : $c;
        }, array_values($r)), ',', '"', '');
    }
    exit;
}
