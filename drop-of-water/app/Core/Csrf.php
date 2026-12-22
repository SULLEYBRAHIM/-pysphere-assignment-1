<?php
declare(strict_types=1);

namespace App\Core;

/** One random token per session, checked on every POST by the front controller. */
final class Csrf
{
    public static function token(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function check(): void
    {
        $sent = (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($sent === '' || !hash_equals(self::token(), $sent)) {
            throw new HttpException(419, 'This form expired. Go back, refresh the page and try again.');
        }
    }
}
