<?php
/**
 * Conexión y esquema compartidos por api.php y admin.php.
 * Sin config.php usa SQLite en data/ (bloqueada al público). Con config.php se puede usar MySQL.
 *
 * El esquema se verifica una sola vez por base (PRAGMA user_version en SQLite, un archivo
 * marcador en MySQL). Antes se ejecutaban CREATE/ALTER en cada request, incluso en cada poll.
 */
$cfgFile = __DIR__ . '/../config.php';
$dataDir = __DIR__ . '/../data';
if (!is_dir($dataDir)) @mkdir($dataDir, 0750, true);
if (!is_file($dataDir . '/.htaccess')) @file_put_contents($dataDir . '/.htaccess', "Require all denied\n");
if (!defined('TRUCO_DATA_DIR')) define('TRUCO_DATA_DIR', $dataDir);

if (is_file($cfgFile)) {
    $CFG = require $cfgFile;
} else {
    $CFG = ['dsn' => 'sqlite:' . $dataDir . '/truco.sqlite'];
}
$GLOBALS['CFG'] = $CFG;

function is_mysql(): bool { return str_starts_with($GLOBALS['CFG']['dsn'], 'mysql'); }
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $C = $GLOBALS['CFG'];
    $pdo = new PDO($C['dsn'], $C['user'] ?? null, $C['pass'] ?? null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $mysql = is_mysql();
    $schemaVersion = 2;
    $marker = TRUCO_DATA_DIR . '/.schema-' . substr(md5($C['dsn']), 0, 12);
    $ready = $mysql
        ? is_file($marker)
        : ((int)$pdo->query('PRAGMA user_version')->fetchColumn() >= $schemaVersion);

    if (!$ready) {
        if ($mysql) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_rooms (
                 code VARCHAR(8) PRIMARY KEY, state MEDIUMTEXT NOT NULL, version INT NOT NULL DEFAULT 0,
                 tok0 CHAR(32) NOT NULL, tok1 CHAR(32) NULL, name0 VARCHAR(24) NOT NULL, name1 VARCHAR(24) NULL,
                 seen0 INT NOT NULL DEFAULT 0, seen1 INT NOT NULL DEFAULT 0, updated INT NOT NULL, INDEX(updated)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_stats (day CHAR(10) NOT NULL, metric VARCHAR(60) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY(day, metric)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_rooms (
                 code TEXT PRIMARY KEY, state TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 0,
                 tok0 TEXT NOT NULL, tok1 TEXT NULL, name0 TEXT NOT NULL, name1 TEXT NULL,
                 seen0 INTEGER NOT NULL DEFAULT 0, seen1 INTEGER NOT NULL DEFAULT 0, updated INTEGER NOT NULL)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_stats (day TEXT NOT NULL, metric TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(day, metric))");
        }
        // migración: fecha de creación de cada sala (para el panel)
        try { $pdo->query('SELECT created FROM truco_rooms LIMIT 1'); }
        catch (PDOException $e) { $pdo->exec('ALTER TABLE truco_rooms ADD COLUMN created INT NOT NULL DEFAULT 0'); }
        if ($mysql) @file_put_contents($marker, (string)$schemaVersion, LOCK_EX);
        else $pdo->exec('PRAGMA user_version=' . $schemaVersion);
    }
    // busy_timeout es por conexión, así que se aplica siempre (es una sola instrucción barata).
    if (!$mysql) $pdo->exec('PRAGMA busy_timeout=4000');
    return $pdo;
}
function begin(): void { is_mysql() ? db()->beginTransaction() : db()->exec('BEGIN IMMEDIATE'); }
function commit(): void { is_mysql() ? db()->commit() : db()->exec('COMMIT'); }
function rollback(): void { try { is_mysql() ? db()->rollBack() : db()->exec('ROLLBACK'); } catch (Throwable $e) {} }

/** Suma 1 a una métrica del día (hora de Argentina). */
function stat_inc(string $metric, int $by = 1): void {
    $day = (new DateTime('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
    $sql = is_mysql()
        ? 'INSERT INTO truco_stats (day, metric, n) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE n = n + VALUES(n)'
        : 'INSERT INTO truco_stats (day, metric, n) VALUES (?, ?, ?) ON CONFLICT(day, metric) DO UPDATE SET n = n + excluded.n';
    db()->prepare($sql)->execute([$day, $metric, $by]);
}
