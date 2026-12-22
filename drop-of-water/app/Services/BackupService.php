<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\RuleException;
use App\Core\Settings;
use PDO;

/**
 * Database backup and restore in plain PHP, so it works on any XAMPP machine
 * without knowing where mysqldump lives.
 *
 * A backup is ordinary gzipped SQL (phpMyAdmin can import it) with one
 * statement per line and a signature on the last line. Restore refuses a file
 * whose signature does not match, because restoring runs whatever SQL it holds.
 */
final class BackupService
{
    private const MARK = '-- SIGNATURE ';

    public static function folder(): string
    {
        return BASE_PATH . '/storage/backups/';
    }

    public static function create(string $kind = 'manual'): string
    {
        $pdo = Database::pdo();
        $name = 'dow-' . date('Ymd-His', strtotime(Clock::now())) . "-$kind-" . bin2hex(random_bytes(3)) . '.sql.gz';
        $lines = ['-- DROP OF WATER backup ' . Clock::now(), 'SET NAMES utf8mb4;', 'SET FOREIGN_KEY_CHECKS=0;'];
        // One consistent snapshot even while people are working.
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            foreach (Database::column("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME") as $table) {
                $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
                $lines[] = "DROP TABLE IF EXISTS `$table`;";
                $lines[] = str_replace(["\r", "\n"], ' ', $create) . ';';
                $rows = $pdo->query("SELECT * FROM `$table`", PDO::FETCH_NUM);
                $batch = [];
                foreach ($rows as $row) {
                    $batch[] = '(' . implode(',', array_map(static fn ($v) => $v === null ? 'NULL' : (is_int($v) ? (string) $v : self::quote($pdo, (string) $v)), $row)) . ')';
                    if (count($batch) === 200) {
                        $lines[] = "INSERT INTO `$table` VALUES " . implode(',', $batch) . ';';
                        $batch = [];
                    }
                }
                if ($batch) {
                    $lines[] = "INSERT INTO `$table` VALUES " . implode(',', $batch) . ';';
                }
            }
            foreach (Database::column('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()') as $trigger) {
                $sql = $pdo->query("SHOW CREATE TRIGGER `$trigger`")->fetch(PDO::FETCH_ASSOC)['SQL Original Statement'];
                // Drop the definer: that user may not exist on another machine.
                $lines[] = str_replace(["\r", "\n"], ' ', (string) preg_replace('/^CREATE\s+DEFINER=\S+\s+/i', 'CREATE ', $sql)) . ';';
            }
        } finally {
            $pdo->exec('COMMIT');
        }
        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
        $sql = implode("\n", $lines) . "\n";
        $data = gzencode($sql . self::MARK . Crypto::sign($sql) . "\n", 6);
        if (@file_put_contents(self::folder() . $name, $data) !== strlen($data)) {
            @unlink(self::folder() . $name);
            throw new RuleException('The backup could not be written. Check that storage/backups is writable and the disk has space.');
        }
        Database::insert('system_backups', ['filename' => $name, 'size_bytes' => strlen($data), 'kind' => $kind, 'created_by' => Auth::id(), 'created_at' => Clock::now()]);
        Audit::log('backup.created', "Created $kind backup $name", 'backup');
        return $name;
    }

    /** quote() plus line breaks as \n, so each statement stays on one line. */
    private static function quote(PDO $pdo, string $value): string
    {
        return str_replace(["\r", "\n"], ['\r', '\n'], $pdo->quote($value));
    }

    /** Matches the list with the files, so a file copied into the folder can be restored. */
    public static function sync(): array
    {
        $files = [];
        foreach (glob(self::folder() . 'dow-*.sql.gz') ?: [] as $path) {
            $files[basename($path)] = $path;
        }
        $known = Database::column('SELECT filename FROM system_backups');
        foreach ($files as $name => $path) {
            if (!in_array($name, $known, true) && self::validName($name)) {
                Database::insert('system_backups', ['filename' => $name, 'size_bytes' => (int) filesize($path), 'kind' => preg_match('/-(automatic|safety)-/', $name, $m) ? $m[1] : 'manual', 'created_at' => date('Y-m-d H:i:s', (int) filemtime($path))]);
            }
        }
        foreach (array_diff($known, array_keys($files)) as $gone) {
            Database::run('DELETE FROM system_backups WHERE filename=?', [$gone]);
        }
        return Database::all('SELECT b.*, u.full_name AS staff FROM system_backups b LEFT JOIN users u ON u.id=b.created_by ORDER BY b.created_at DESC, b.id DESC');
    }

    public static function validName(string $name): bool
    {
        return preg_match('/^dow-[0-9]{8}-[0-9]{6}-(manual|automatic|safety)-[0-9a-f]{6}\.sql\.gz$/D', $name) === 1;
    }

    public static function path(string $name): string
    {
        if (!self::validName($name) || !is_file(self::folder() . $name)) {
            throw new RuleException('Backup file not found.');
        }
        return self::folder() . $name;
    }

    public static function delete(string $name): void
    {
        unlink(self::path($name));
        Database::run('DELETE FROM system_backups WHERE filename=?', [$name]);
        Audit::log('backup.deleted', "Deleted backup $name", 'backup');
    }

    /**
     * Replaces the whole database with a backup, after taking a safety copy.
     * If a statement fails, the safety copy is put back.
     */
    public static function restore(string $name): string
    {
        $statements = self::read($name);
        $user = Auth::user();
        $safety = self::create('safety');
        @set_time_limit(0);
        try {
            self::execute($statements);
        } catch (\Throwable $error) {
            error_log('Restore failed: ' . $error->getMessage());
            self::execute(self::read($safety));
            throw new RuleException('The restore failed and the previous data was put back. Details are in storage/logs/php-error.log.');
        }
        Settings::forget();
        MemberLedger::forgetPolicy();
        self::sync();
        // The person who restored may not exist in the older data.
        $still = Database::value('SELECT id FROM users WHERE id=? AND username=?', [$user['id'] ?? 0, $user['username'] ?? '']);
        Database::insert('audit_logs', ['user_id' => $still, 'action' => 'backup.restored', 'entity_type' => 'backup', 'description' => "Restored $name; previous data saved as $safety by " . ($user['full_name'] ?? 'system'), 'created_at' => Clock::now()]);
        return $safety;
    }

    /** @return string[] verified SQL statements */
    private static function read(string $name): array
    {
        $sql = @gzdecode((string) file_get_contents(self::path($name)));
        $at = $sql === false ? false : strrpos($sql, self::MARK);
        if ($at === false || !hash_equals(Crypto::sign(substr($sql, 0, $at)), trim(substr($sql, $at + strlen(self::MARK))))) {
            throw new RuleException('This file is damaged, or was made on another installation. To move data between computers, copy storage/app.key as well.');
        }
        return array_filter(explode("\n", substr($sql, 0, $at)), static fn ($line) => $line !== '' && strncmp($line, '--', 2) !== 0);
    }

    private static function execute(array $statements): void
    {
        $pdo = Database::pdo();
        try {
            foreach ($statements as $statement) {
                $pdo->exec(rtrim($statement, ';'));
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /** Called by the scheduled task: one automatic backup a day, old ones removed. */
    public static function automatic(): ?string
    {
        if (!Settings::on('backup_auto') || substr(Clock::now(), 11, 5) < Settings::get('backup_time', '23:30')) {
            return null;
        }
        if (Database::value("SELECT 1 FROM system_backups WHERE kind='automatic' AND created_at>=?", [Clock::today() . ' 00:00:00'])) {
            return null;
        }
        $name = self::create('automatic');
        $keep = max(1, Settings::int('backup_keep', 14));
        foreach (array_slice(Database::column("SELECT filename FROM system_backups WHERE kind='automatic' ORDER BY created_at DESC, id DESC"), $keep) as $old) {
            if (self::validName($old) && is_file(self::folder() . $old)) {
                unlink(self::folder() . $old);
            }
            Database::run('DELETE FROM system_backups WHERE filename=?', [$old]);
        }
        return $name;
    }
}
