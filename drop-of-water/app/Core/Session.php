<?php
declare(strict_types=1);

namespace App\Core;

/** Hardened PHP session: strict IDs, HttpOnly + SameSite cookie, idle and absolute timeouts. */
final class Session
{
    public static function start(string $cookiePath): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '43200');
        session_name('DOWSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => $cookiePath === '' ? '/' : $cookiePath . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Ends the login if it has been idle or open for too long. Returns true when it expired. */
    public static function expireIfStale(int $idleMinutes, int $absoluteHours): bool
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $now = time();
        $stale = $now - ($_SESSION['last_seen'] ?? 0) > $idleMinutes * 60
            || $now - ($_SESSION['signed_in_at'] ?? 0) > $absoluteHours * 3600;
        if ($stale) {
            self::reset();
            return true;
        }
        $_SESSION['last_seen'] = $now;
        return false;
    }

    /** Empties the session and issues a new ID. */
    public static function reset(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return mixed value removed from the session */
    public static function pull(string $key, $default = null)
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $value;
    }
}
