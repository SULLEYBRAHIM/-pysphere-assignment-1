<?php
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), (string)$sent)) {
        http_response_code(400);
        exit('Invalid form token. Go back, reload the page and try again.');
    }
}

function setting(string $name, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (q('SELECT name, value FROM settings')->fetchAll() as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache[$name] ?? $default;
}

function audit(string $action, string $details = ''): void
{
    q('INSERT INTO audit_log (user_id, action, details) VALUES (?,?,?)',
      [current_user()['id'] ?? null, $action, mb_substr($details, 0, 500)]);
}

function departments(): array
{
    return q('SELECT id, name FROM departments ORDER BY id')->fetchAll();
}

function shift_types(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (q('SELECT * FROM shift_types ORDER BY sort_order, code')->fetchAll() as $r) {
            $cache[$r['code']] = $r;
        }
    }
    return $cache;
}

function month_name(int $m): string
{
    return date('F', mktime(0, 0, 0, $m, 1, 2000));
}

/** Reads ?year=&month= with sane defaults (current month). */
function requested_month(): array
{
    $y = (int)($_GET['year'] ?? date('Y'));
    $m = (int)($_GET['month'] ?? date('n'));
    if ($m < 1 || $m > 12) { $m = (int)date('n'); }
    if ($y < 2000 || $y > 2100) { $y = (int)date('Y'); }
    return [$y, $m];
}

function shift_badge(?string $code): string
{
    if ($code === null || $code === '') {
        return '<span class="badge badge-empty">–</span>';
    }
    $st = shift_types()[$code] ?? null;
    $color = $st['color'] ?? '#888';
    return '<span class="badge" style="background:' . e($color) . '" title="' . e($st['name'] ?? $code) . '">' . e($code) . '</span>';
}

function fmt_time(?string $t): string
{
    return $t ? date('g:i a', strtotime($t)) : '';
}
