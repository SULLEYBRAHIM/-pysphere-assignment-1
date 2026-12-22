<?php
declare(strict_types=1);

namespace App\Core;

/** Typed access to request input. */
final class Request
{
    public static string $base = ''; // URL prefix, e.g. /drop-of-water
    public static string $path = '/';

    /** Works out the URL prefix so the app runs from any folder under htdocs. */
    public static function boot(): void
    {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $public = rtrim(dirname($script), '/');                       // /drop-of-water/public
        $uri = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/')[0]);
        $root = preg_replace('#/public$#', '', $public);
        // Called through the root .htaccess the browser never sees "/public".
        self::$base = $public !== $root && strpos($uri . '/', $public . '/') === 0 ? $public : $root;
        $path = substr($uri, strlen(self::$base));
        self::$path = '/' . trim((string) preg_replace('#^/index\.php#', '', $path), '/');
    }

    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    public static function isHttps(): bool
    {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    public static function wantsJson(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    }

    /** Trimmed text from POST, else GET. Arrays and invalid UTF-8 become ''. */
    public static function str(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? $default;
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return $default;
        }
        return trim(str_replace("\0", '', $value));
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::str($key);
        return preg_match('/^\d{1,9}$/', $value) ? (int) $value : $default;
    }

    public static function bool(string $key): bool
    {
        return self::str($key) === '1';
    }

    public static function date(string $key, ?string $default = null): ?string
    {
        $value = self::str($key);
        return Dates::valid($value) ? $value : $default;
    }

    /** @return int[] */
    public static function ints(string $key): array
    {
        $value = $_POST[$key] ?? [];
        return is_array($value) ? array_values(array_filter(array_map(static fn ($v) => is_string($v) ? (int) $v : 0, $value))) : [];
    }

    public static function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    }

    public static function agent(): string
    {
        return mb_substr(mb_scrub((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli')), 0, 255);
    }

    /** Scheme and host of this request plus the app prefix. */
    public static function origin(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
            $host = 'localhost';
        }
        return (self::isHttps() ? 'https://' : 'http://') . $host . self::$base;
    }
}
