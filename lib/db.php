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
    $schemaVersion = 3;
    $marker = TRUCO_DATA_DIR . '/.schema-' . substr(md5($C['dsn']), 0, 12);
    $ready = $mysql
        ? (is_file($marker) && (int)@file_get_contents($marker) >= $schemaVersion)
        : ((int)$pdo->query('PRAGMA user_version')->fetchColumn() >= $schemaVersion);

    if (!$ready) {
        if ($mysql) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_rooms (
                 code VARCHAR(8) PRIMARY KEY, state MEDIUMTEXT NOT NULL, version INT NOT NULL DEFAULT 0,
                 tok0 CHAR(32) NOT NULL, tok1 CHAR(32) NULL, name0 VARCHAR(24) NOT NULL, name1 VARCHAR(24) NULL,
                 pid0 CHAR(32) NULL, pid1 CHAR(32) NULL,
                 seen0 INT NOT NULL DEFAULT 0, seen1 INT NOT NULL DEFAULT 0, updated INT NOT NULL, INDEX(updated)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_stats (day CHAR(10) NOT NULL, metric VARCHAR(60) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY(day, metric)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_players (
                 id CHAR(32) PRIMARY KEY, kind VARCHAR(8) NOT NULL DEFAULT 'guest',
                 username VARCHAR(24) NULL, email VARCHAR(120) NULL, pass_hash VARCHAR(255) NULL,
                 display_name VARCHAR(32) NOT NULL, created INT NOT NULL, last_seen INT NOT NULL,
                 wins INT NOT NULL DEFAULT 0, losses INT NOT NULL DEFAULT 0, streak INT NOT NULL DEFAULT 0,
                 best_streak INT NOT NULL DEFAULT 0, week_key CHAR(8) NOT NULL DEFAULT '',
                 week_points INT NOT NULL DEFAULT 0, week_wins INT NOT NULL DEFAULT 0, week_games INT NOT NULL DEFAULT 0,
                 owned TEXT NULL, equipped TEXT NULL, premium TINYINT NOT NULL DEFAULT 0,
                 UNIQUE KEY uq_player_username (username), UNIQUE KEY uq_player_email (email),
                 INDEX player_last_seen (last_seen)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_sessions (
                 token_hash CHAR(64) PRIMARY KEY, player_id CHAR(32) NOT NULL, created INT NOT NULL, expires INT NOT NULL,
                 INDEX player_sessions (player_id), INDEX session_expires (expires)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_weekly (
                 week CHAR(8) NOT NULL, player_id CHAR(32) NOT NULL, points INT NOT NULL DEFAULT 0,
                 wins INT NOT NULL DEFAULT 0, games INT NOT NULL DEFAULT 0, best_streak INT NOT NULL DEFAULT 0,
                 PRIMARY KEY(week, player_id), INDEX weekly_points (week, points)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_queue (
                 player_id CHAR(32) PRIMARY KEY, target INT NOT NULL, joined_at INT NOT NULL,
                 status VARCHAR(10) NOT NULL DEFAULT 'waiting', room VARCHAR(8) NULL,
                 INDEX queue_status (status, target, joined_at)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_challenges (
                 id CHAR(32) PRIMARY KEY, from_id CHAR(32) NOT NULL, to_id CHAR(32) NOT NULL,
                 status VARCHAR(10) NOT NULL DEFAULT 'pending', room VARCHAR(8) NULL,
                 created INT NOT NULL, expires INT NOT NULL,
                 INDEX challenge_to (to_id, status), INDEX challenge_from (from_id, status)
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_rooms (
                 code TEXT PRIMARY KEY, state TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 0,
                 tok0 TEXT NOT NULL, tok1 TEXT NULL, name0 TEXT NOT NULL, name1 TEXT NULL,
                 pid0 TEXT NULL, pid1 TEXT NULL,
                 seen0 INTEGER NOT NULL DEFAULT 0, seen1 INTEGER NOT NULL DEFAULT 0, updated INTEGER NOT NULL)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_stats (day TEXT NOT NULL, metric TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(day, metric))");
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_players (
                 id TEXT PRIMARY KEY, kind TEXT NOT NULL DEFAULT 'guest',
                 username TEXT NULL UNIQUE, email TEXT NULL UNIQUE, pass_hash TEXT NULL,
                 display_name TEXT NOT NULL, created INTEGER NOT NULL, last_seen INTEGER NOT NULL,
                 wins INTEGER NOT NULL DEFAULT 0, losses INTEGER NOT NULL DEFAULT 0, streak INTEGER NOT NULL DEFAULT 0,
                 best_streak INTEGER NOT NULL DEFAULT 0, week_key TEXT NOT NULL DEFAULT '',
                 week_points INTEGER NOT NULL DEFAULT 0, week_wins INTEGER NOT NULL DEFAULT 0, week_games INTEGER NOT NULL DEFAULT 0,
                 owned TEXT NULL, equipped TEXT NULL, premium INTEGER NOT NULL DEFAULT 0)");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_players_last_seen ON truco_players(last_seen)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_sessions (
                 token_hash TEXT PRIMARY KEY, player_id TEXT NOT NULL, created INTEGER NOT NULL, expires INTEGER NOT NULL)");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sessions_player ON truco_sessions(player_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sessions_expires ON truco_sessions(expires)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_weekly (
                 week TEXT NOT NULL, player_id TEXT NOT NULL, points INTEGER NOT NULL DEFAULT 0,
                 wins INTEGER NOT NULL DEFAULT 0, games INTEGER NOT NULL DEFAULT 0, best_streak INTEGER NOT NULL DEFAULT 0,
                 PRIMARY KEY(week, player_id))");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_weekly_points ON truco_weekly(week, points)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_queue (
                 player_id TEXT PRIMARY KEY, target INTEGER NOT NULL, joined_at INTEGER NOT NULL,
                 status TEXT NOT NULL DEFAULT 'waiting', room TEXT NULL)");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_queue_status ON truco_queue(status, target, joined_at)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS truco_challenges (
                 id TEXT PRIMARY KEY, from_id TEXT NOT NULL, to_id TEXT NOT NULL,
                 status TEXT NOT NULL DEFAULT 'pending', room TEXT NULL,
                 created INTEGER NOT NULL, expires INTEGER NOT NULL)");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_challenge_to ON truco_challenges(to_id, status)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_challenge_from ON truco_challenges(from_id, status)');
        }

        // Migraciones de columnas para bases creadas por versiones anteriores.
        $addColumn = function (string $table, string $col, string $def) use ($pdo): void {
            try { $pdo->query("SELECT $col FROM $table LIMIT 1"); }
            catch (PDOException $e) { $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def"); }
        };
        $addColumn('truco_rooms', 'created', 'INT NOT NULL DEFAULT 0');
        $addColumn('truco_rooms', 'pid0', 'CHAR(32) NULL');
        $addColumn('truco_rooms', 'pid1', 'CHAR(32) NULL');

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
