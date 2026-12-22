<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Encrypts provider credentials and signs backups with storage/app.key, a
 * random key created on first use. Keep a copy of that file with your backups.
 */
final class Crypto
{
    private static ?string $key = null;

    private static function key(): string
    {
        if (self::$key === null) {
            $file = BASE_PATH . '/storage/app.key';
            if (!is_file($file)) {
                // 'x' fails if another request created the file first.
                $handle = @fopen($file, 'x');
                if ($handle) {
                    fwrite($handle, base64_encode(random_bytes(32)));
                    fclose($handle);
                    @chmod($file, 0600);
                }
            }
            $key = base64_decode(trim((string) @file_get_contents($file)), true);
            if ($key === false || strlen($key) !== 32) {
                throw new \RuntimeException('storage/app.key is missing or unreadable. Check that the storage folder is writable.');
            }
            self::$key = $key;
        }
        return self::$key;
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cipher);
    }

    /** Returns '' when the value was written with a different key. */
    public static function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 28) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    public static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, self::key());
    }
}
