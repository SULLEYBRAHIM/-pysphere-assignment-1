<?php
declare(strict_types=1);

namespace App\Core;

/** Key/value settings from the settings table, loaded once per request. */
final class Settings
{
    private static ?array $cache = null;

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::all('SELECT setting_key, setting_value, is_secret FROM settings') as $row) {
                self::$cache[$row['setting_key']] = $row;
            }
        }
        return self::$cache;
    }

    public static function get(string $key, string $default = ''): string
    {
        $row = self::load()[$key] ?? null;
        if ($row === null) {
            return $default;
        }
        if ($row['is_secret']) {
            return $row['setting_value'] === '' ? '' : Crypto::decrypt($row['setting_value']);
        }
        return $row['setting_value'];
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, (string) $default);
        return is_numeric($value) ? (int) $value : $default;
    }

    public static function on(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function set(string $key, string $value, bool $secret = false): void
    {
        $stored = $secret && $value !== '' ? Crypto::encrypt($value) : $value;
        Database::run(
            'INSERT INTO settings (setting_key, setting_value, is_secret, updated_by, updated_at) VALUES (?,?,?,?,?)
             ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by), updated_at=VALUES(updated_at)',
            [$key, $stored, (int) $secret, Auth::id(), Clock::now()]
        );
        self::$cache = null;
    }

    public static function forget(): void
    {
        self::$cache = null;
    }
}
