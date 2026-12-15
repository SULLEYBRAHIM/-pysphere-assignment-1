<?php
declare(strict_types=1);

namespace Ayu\Core;

final class Session
{
    public static function start(int $idleMinutes): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('AYUSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => self::cookiePath(),
            'httponly' => true,
            'secure'   => $secure,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $last = $_SESSION['_last_activity'] ?? $now;
        if (!empty($_SESSION['uid']) && ($now - $last) > $idleMinutes * 60) {
            $_SESSION = [];
            session_regenerate_id(true);
            self::flash('info', 'You were signed out after a period of inactivity.');
        }
        $_SESSION['_last_activity'] = $now;
    }

    private static function cookiePath(): string
    {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return rtrim($dir, '/') . '/';
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public static function takeFlashes(): array
    {
        $flashes = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $flashes;
    }

    public static function rememberInput(array $input): void
    {
        unset($input['_token'], $input['_back'], $input['password'], $input['current_password'], $input['new_password'], $input['confirm_password']);
        $_SESSION['_old'] = $input;
    }

    public static function clearInput(): void
    {
        unset($_SESSION['_old']);
    }
}
