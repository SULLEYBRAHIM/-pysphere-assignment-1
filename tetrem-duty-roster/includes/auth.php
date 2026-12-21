<?php
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q('SELECT u.*, s.full_name, s.department_id
                         FROM users u LEFT JOIN staff s ON s.id = u.staff_id
                        WHERE u.id = ?', [$_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    $page = basename($_SERVER['SCRIPT_NAME']);
    if ($u['must_change_password'] && !in_array($page, ['account.php', 'logout.php'], true)) {
        flash('warning', 'Please set a new password before continuing.');
        redirect('account.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('Only the head of department (admin) can open this page.');
    }
    return $u;
}

function attempt_login(string $username, string $password): bool
{
    $u = q('SELECT * FROM users WHERE username = ?', [$username])->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        q('UPDATE users SET last_login = NOW() WHERE id = ?', [$u['id']]);
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        return true;
    }
    return false;
}
