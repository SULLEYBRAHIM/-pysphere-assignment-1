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
    return 'index.php' . ($query ? '?' . http_build_query($query) : '');
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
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
        'unmatched' => 'warn', 'poor' => 'bad', 'disposed' => 'muted', 'locked' => 'bad',
    ];
    $class = $map[$status] ?? 'muted';
    return '<span class="badge badge-' . $class . '">' . e(ucfirst(str_replace('_', ' ', $status))) . '</span>';
}

function role_label(string $role): string
{
    return \Ayu\Core\Permissions::ROLES[$role] ?? ucfirst($role);
}
