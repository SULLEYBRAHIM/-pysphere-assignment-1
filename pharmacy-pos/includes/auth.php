<?php
const ROLES = ['admin' => 'Administrator', 'pharmacist' => 'Pharmacist', 'cashier' => 'Cashier'];
const MAX_ATTEMPTS = 5;
const LOCK_MINUTES = 15;

function user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null
            : row('SELECT id, username, full_name, role, must_change_password, password_hash FROM users WHERE id=? AND active=1', [$_SESSION['uid']]);
        // Changing a password signs out every other session of that user.
        if ($u && !hash_equals($_SESSION['pw'] ?? '', pw_stamp($u['password_hash']))) $u = null;
    }
    return $u;
}

function pw_stamp(string $hash): string { return hash('sha256', $hash); }

function has_role(string ...$roles): bool { return user() && in_array(user()['role'], $roles, true); }

/** Gate for every page. No arguments means any signed-in user. */
function require_login(string ...$roles): array
{
    $u = user();
    if (!$u) {
        if (defined('API')) json_out(['error' => 'Your session has ended. Sign in again.'], 401);
        redirect('login.php');
    }
    if ($u['must_change_password'] && basename($_SERVER['SCRIPT_NAME']) !== 'profile.php') {
        if (defined('API')) json_out(['error' => 'Change your password first.'], 403);
        redirect('profile.php');
    }
    if ($roles && !in_array($u['role'], $roles, true)) {
        if (defined('API')) json_out(['error' => 'Your role cannot do this.'], 403);
        http_response_code(403);
        page_header('No access');
        echo '<div class="panel"><p>Your role (' . e(ROLES[$u['role']]) . ') cannot open this page.</p></div>';
        page_footer();
        exit;
    }
    return $u;
}

function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }

/** True on POST with a good token, false on GET. A bad token stops the request. */
function is_post(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return false;
    $sent = $_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        if (defined('API')) json_out(['error' => 'The page is out of date. Reload it and try again.'], 419);
        http_response_code(419);
        // PHP empties $_POST when an upload is over post_max_size.
        if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) exit('That file is too large to upload. Go back and choose a smaller picture.');
        exit('The form expired. Go back, reload the page and try again.');
    }
    return true;
}

/** Checks a username and password with a lockout after repeated failures. */
function check_credentials(string $username, string $password): array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $username = mb_substr($username, 0, 50);
    $fails = (int)val('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip=? AND attempted_at > NOW() - INTERVAL ' . LOCK_MINUTES . ' MINUTE', [$username, $ip]);
    if ($fails >= MAX_ATTEMPTS) {
        throw new UserError('Too many failed attempts. Wait ' . LOCK_MINUTES . ' minutes and try again.');
    }
    $u = row('SELECT * FROM users WHERE username=? AND active=1', [$username]);
    // Hash something either way so response time doesn't reveal which usernames exist.
    $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$ITHH/m5DI1RcHiciahzbjejG4R2AfV0reQnMbVMhfbT65gLoSly7y');
    if (!$u || !$ok) {
        insert('login_attempts', ['username' => $username, 'ip' => $ip]);
        throw new UserError('Wrong username or password.');
    }
    run('DELETE FROM login_attempts WHERE username=? AND ip=?', [$username, $ip]);
    return $u;
}

function check_new_password(string $new, string $username): void
{
    if (strlen($new) < 8) throw new UserError('The password needs at least 8 characters.');
    if (strlen($new) > 72) throw new UserError('The password can be at most 72 bytes.');
    if (strcasecmp($new, $username) === 0 || in_array($new, ['admin123', 'pharma123', 'cashier123'], true)) {
        throw new UserError('Pick a password that is not your username or a demo password.');
    }
}
