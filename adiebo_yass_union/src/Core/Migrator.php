<?php
declare(strict_types=1);

namespace Ayu\Core;

/** Applies numbered SQL files from database/migrations exactly once each. */
final class Migrator
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Create the database if it does not exist (needs CREATE privilege). */
    public static function createDatabase(array $cfg): void
    {
        $server = new Database($cfg, false);
        $name = str_replace('`', '', (string) $cfg['database']);
        $server->pdo()->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    /** @return list<string> versions applied by this call */
    public function migrate(): array
    {
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) NOT NULL PRIMARY KEY,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );
        $done = array_flip($this->db->all('SELECT version FROM schema_migrations') ? array_column($this->db->all('SELECT version FROM schema_migrations'), 'version') : []);
        $applied = [];
        foreach ($this->pending($done) as $version => $file) {
            foreach (self::statements((string) file_get_contents($file)) as $sql) {
                $this->db->pdo()->exec($sql);
            }
            $this->db->run('INSERT INTO schema_migrations (version) VALUES (?)', [$version]);
            $applied[] = $version;
        }
        return $applied;
    }

    /** @return array<string,string> version => file path */
    private function pending(array $done): array
    {
        $files = glob(AYU_ROOT . '/database/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (!isset($done[$version])) {
                $out[$version] = $file;
            }
        }
        return $out;
    }

    /** @return list<string> */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn (string $line) => !preg_match('/^\s*--/', $line)
        );
        $parts = preg_split('/;\s*(\R|$)/', implode("\n", $lines)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }

    public function status(): array
    {
        try {
            $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
        } catch (\PDOException) {
            $done = [];
        }
        $files = array_map(static fn ($f) => basename($f, '.sql'), glob(AYU_ROOT . '/database/migrations/*.sql') ?: []);
        sort($files);
        return array_map(static fn ($v) => ['version' => $v, 'applied' => in_array($v, $done, true)], $files);
    }
}
