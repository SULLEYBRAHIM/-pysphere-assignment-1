<?php
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = config();
    $pdo = new PDO(
        "mysql:host={$c['db_host']};port={$c['db_port']};dbname={$c['db_name']};charset=utf8mb4",
        $c['db_user'], $c['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    // CURDATE() decides what counts as expired, so MySQL must share PHP's clock.
    // READ COMMITTED: a checkout that waited on a lock must see the committed stock.
    $pdo->exec("SET time_zone = '" . date('P') . "', SESSION sql_mode = 'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return $pdo;
}

function config(): array
{
    static $c = null;
    return $c ?? $c = require __DIR__ . '/../config.php';
}

function run(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function rows(string $sql, array $args = []): array { return run($sql, $args)->fetchAll(); }
function row(string $sql, array $args = []): ?array { return run($sql, $args)->fetch() ?: null; }
function val(string $sql, array $args = []) { return run($sql, $args)->fetchColumn(); }

function insert(string $table, array $data): int
{
    run("INSERT INTO `$table` (`" . implode('`,`', array_keys($data)) . '`) VALUES (' . marks($data) . ')', array_values($data));
    return (int)db()->lastInsertId();
}

function update(string $table, int $id, array $data): void
{
    run("UPDATE `$table` SET `" . implode('`=?,`', array_keys($data)) . '`=? WHERE id=?', array_merge(array_values($data), [$id]));
}

/** Runs $fn in a transaction, retrying when InnoDB picks us as a deadlock victim. */
function tx(callable $fn)
{
    for ($try = 1; ; $try++) {
        db()->beginTransaction();
        try {
            $r = $fn();
            db()->commit();
            return $r;
        } catch (Throwable $ex) {
            if (db()->inTransaction()) db()->rollBack();
            if ($ex instanceof PDOException && (int)($ex->errorInfo[1] ?? 0) === 1213 && $try < 3) continue;
            throw $ex;
        }
    }
}

function is_duplicate(Throwable $ex): bool
{
    return $ex instanceof PDOException && (int)($ex->errorInfo[1] ?? 0) === 1062;
}

function setting(string $name): string
{
    static $all = null;
    if ($all === null || $name === '') $all = array_column(rows('SELECT name, value FROM settings'), 'value', 'name');
    return $all[$name] ?? '';
}

function audit(string $action, string $details = '', ?int $userId = null): void
{
    insert('audit_log', [
        'user_id' => $userId ?? ($_SESSION['uid'] ?? null),
        'action' => $action,
        'details' => mb_substr($details, 0, 500),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'cli',
    ]);
}
