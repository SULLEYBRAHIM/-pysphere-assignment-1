<?php
declare(strict_types=1);

namespace App\Core;

/** Read-only access to config/config.php. */
final class Config
{
    private static ?array $values = null;

    /** @return mixed */
    public static function get(string $key, $default = null)
    {
        self::$values ??= require BASE_PATH . '/config/config.php';
        return self::$values[$key] ?? $default;
    }
}
