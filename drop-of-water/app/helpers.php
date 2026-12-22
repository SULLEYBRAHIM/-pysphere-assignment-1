<?php
/** Small functions used throughout the templates. */
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Money;
use App\Core\Request;

/** Escapes text for HTML. Every value printed in a template goes through this. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/', array $query = []): string
{
    $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
    return str_replace('%2F', '/', rawurlencode(Request::$base)) . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
}

/** Asset URL with the file's modification time, so browsers pick up changes. */
function asset(string $path): string
{
    return url('assets/' . $path) . '?v=' . (int) @filemtime(BASE_PATH . '/public/assets/' . $path);
}

function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true"><use href="' . asset('img/icons.svg') . '#' . e($name) . '"></use></svg>';
}

/** Money from a DECIMAL string. */
function money($decimal): string
{
    return Money::format(Money::minor($decimal));
}

/** "21 Dec 2026", or a dash for no date. */
function fdate(?string $date, string $format = 'j M Y'): string
{
    return $date ? date($format, strtotime($date)) : '–';
}

function fdatetime(?string $date): string
{
    return fdate($date, 'j M Y, g:ia');
}

function can(string $permission): bool
{
    return Auth::can($permission);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Unique per rendered form; the server refuses to post the same one twice. */
function once_field(): string
{
    return '<input type="hidden" name="_once" value="' . bin2hex(random_bytes(16)) . '">';
}

/** What the person typed before a validation error, else the given default. */
function old(string $key, $default = ''): string
{
    $value = $GLOBALS['old_input'][$key] ?? $default;
    return is_scalar($value) ? (string) $value : '';
}

function plural(int $count, string $one, ?string $many = null): string
{
    return number_format($count) . ' ' . ($count === 1 ? $one : ($many ?? $one . 's'));
}

/** Coloured status label. */
function badge(string $status, ?string $text = null): string
{
    $tones = [
        'active' => 'good', 'approved' => 'good', 'completed' => 'good', 'sent' => 'good', 'paid' => 'good', 'confirmed' => 'good',
        'pending' => 'warn', 'suspended' => 'warn', 'sending' => 'warn', 'expires' => 'warn', 'due' => 'warn',
        'rejected' => 'bad', 'reversed' => 'bad', 'failed' => 'bad', 'disabled' => 'bad', 'overdue' => 'bad',
        'advance' => 'info',
    ];
    return '<span class="badge ' . ($tones[strtolower($status)] ?? 'plain') . '">' . e($text ?? ucfirst($status)) . '</span>';
}

/**
 * One labelled form control with its error message.
 * Options: type, value, required, hint, options (select), attrs, rows, class.
 */
function field(string $name, string $label, array $o = []): string
{
    $type = $o['type'] ?? 'text';
    $error = $GLOBALS['form_errors'][$name] ?? null;
    $value = $type === 'password' ? '' : old($name, $o['value'] ?? '');
    $id = 'f_' . $name;
    $attrs = ' id="' . $id . '" name="' . e($name) . '"' . (!empty($o['required']) ? ' required' : '');
    if ($error || !empty($o['hint'])) {
        $attrs .= ' aria-describedby="' . $id . '_help"';
    }
    if ($error) {
        $attrs .= ' aria-invalid="true"';
    }
    foreach ($o['attrs'] ?? [] as $key => $attr) {
        $attrs .= ' ' . $key . '="' . e($attr) . '"';
    }
    if ($type === 'select') {
        $control = "<select$attrs>";
        foreach ($o['options'] as $key => $text) {
            $control .= '<option value="' . e($key) . '"' . ((string) $key === $value ? ' selected' : '') . '>' . e($text) . '</option>';
        }
        $control .= '</select>';
    } elseif ($type === 'textarea') {
        $control = "<textarea$attrs rows=\"" . (int) ($o['rows'] ?? 3) . '">' . e($value) . '</textarea>';
    } elseif ($type === 'money') {
        $control = '<span class="money-input"><span>' . e(App\Core\Settings::get('currency_symbol', 'GH₵')) . "</span><input type=\"text\" inputmode=\"decimal\" autocomplete=\"off\"$attrs value=\"" . e($value) . '"></span>';
    } elseif ($type === 'password') {
        $control = "<span class=\"password-input\"><input type=\"password\"$attrs><button type=\"button\" class=\"icon-btn\" data-reveal aria-label=\"Show password\">" . icon('eye') . '</button></span>';
    } else {
        $control = '<input type="' . e($type) . '"' . $attrs . ($type === 'file' ? '' : ' value="' . e($value) . '"') . '>';
    }
    $help = $error ? '<small class="error" id="' . $id . '_help">' . e($error) . '</small>'
        : (!empty($o['hint']) ? '<small id="' . $id . '_help">' . e($o['hint']) . '</small>' : '');
    $optional = empty($o['required']) && empty($o['quiet']) ? ' <em>optional</em>' : '';
    return '<div class="field ' . e($o['class'] ?? '') . '"><label for="' . $id . '">' . e($label) . $optional . '</label>' . $control . $help . '</div>';
}

function toggle(string $name, string $label, bool $on, string $hint = ''): string
{
    return '<label class="toggle"><input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '')
        . '><span class="track"></span><span class="toggle-text">' . e($label) . ($hint !== '' ? '<small>' . e($hint) . '</small>' : '') . '</span></label>';
}

/** Page links for a ['page','pages','total'] result, keeping the current filters. */
function pager(array $p): string
{
    $label = '<span>' . plural($p['total'], 'record') . '</span>';
    if ($p['pages'] <= 1) {
        return '<nav class="pager">' . $label . '</nav>';
    }
    $link = static function (int $page, string $text, bool $enabled) {
        $query = array_filter($_GET, 'is_string');
        $query['page'] = $page;
        return $enabled ? '<a class="btn small" href="' . e(url(Request::$path, $query)) . '">' . $text . '</a>' : '<span class="btn small disabled">' . $text . '</span>';
    };
    return '<nav class="pager" aria-label="Pages">' . $label . '<span class="pager-links">'
        . $link($p['page'] - 1, 'Previous', $p['page'] > 1)
        . '<span>Page ' . $p['page'] . ' of ' . $p['pages'] . '</span>'
        . $link($p['page'] + 1, 'Next', $p['page'] < $p['pages']) . '</span></nav>';
}

function avatar(array $member, string $class = ''): string
{
    if (!empty($member['photo'])) {
        return '<img class="avatar ' . e($class) . '" src="' . e(url('photo/' . ($member['member_id'] ?? $member['id']))) . '?v=' . e(substr((string) $member['photo'], 0, 8)) . '" alt="">';
    }
    $words = preg_split('/\s+/', trim((string) $member['full_name'])) ?: [''];
    $initials = mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr((string) end($words), 0, 1) : '');
    return '<span class="avatar ' . e($class) . '" aria-hidden="true">' . e(mb_strtoupper($initials)) . '</span>';
}

function first_name(string $fullName): string
{
    return (string) strtok($fullName, ' ');
}
