<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Thin PDO wrapper. Every value goes through a bound parameter; table and
 * column names used by insert()/update() only ever come from our own code.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static int $depth = 0;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                Config::get('db_host'), Config::get('db_port'), Config::get('db_name'));
            self::$pdo = new PDO($dsn, (string) Config::get('db_user'), (string) Config::get('db_password'), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // real server-side prepared statements
            ]);
            // Strict mode: MySQL must reject bad values, never silently trim money or dates.
            self::$pdo->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$pdo;
    }

    /** Lets the installer and restore start with a fresh connection. */
    public static function disconnect(): void
    {
        self::$pdo = null;
        self::$depth = 0;
    }

    public static function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute(array_values($params));
        return $statement;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return mixed first column of the first row, or null */
    public static function value(string $sql, array $params = [])
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** First column of every row; with two columns, an id => value map. */
    public static function column(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function pairs(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public static function insert(string $table, array $data): int
    {
        $columns = '`' . implode('`,`', array_keys($data)) . '`';
        $marks = implode(',', array_fill(0, count($data), '?'));
        self::run("INSERT INTO `$table` ($columns) VALUES ($marks)", array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(',', array_map(static fn ($c) => "`$c`=?", array_keys($data)));
        return self::run("UPDATE `$table` SET $set WHERE $where", array_merge(array_values($data), $params))->rowCount();
    }

    /**
     * Runs $work inside one database transaction: everything commits together
     * or nothing does. Nested calls join the outer transaction.
     *
     * @template T
     * @param callable():T $work
     * @return T
     */
    public static function transaction(callable $work)
    {
        $pdo = self::pdo();
        if (self::$depth === 0) {
            $pdo->beginTransaction();
        }
        self::$depth++;
        try {
            $result = $work();
            self::$depth--;
            if (self::$depth === 0) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $error) {
            self::$depth = max(0, self::$depth - 1);
            if (self::$depth === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public static function isDuplicate(\PDOException $error): bool
    {
        return (int) ($error->errorInfo[1] ?? 0) === 1062;
    }

    /** "?,?,?" for an IN (...) list. */
    public static function marks(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}
