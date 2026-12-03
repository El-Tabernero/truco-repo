<?php
/**
 * API de salas del truco online. Un solo endpoint, acciones por ?a=
 *   POST a=create  {name, target}          -> {room, token, view}
 *   POST a=join    {room, name}            -> {room, token, view}
 *   GET  a=state   room, token, since      -> {view} o {same:true}
 *   POST a=act     {room, token, action}   -> {view} o {error}
 * Corre en hosting compartido: PHP 8 + MySQL (o SQLite para probar en local). Sin WebSockets: el cliente consulta cada segundo.
 */
declare(strict_types=1);
require __DIR__ . '/lib/truco.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Sin config.php usa una base SQLite propia en data/ (bloqueada por .htaccess). Con config.php se puede usar MySQL.
$cfgFile = __DIR__ . '/config.php';
if (is_file($cfgFile)) {
    $CFG = require $cfgFile;
} else {
    $dataDir = __DIR__ . '/data';
    if (!is_dir($dataDir)) @mkdir($dataDir, 0750, true);
    if (!is_file($dataDir . '/.htaccess')) @file_put_contents($dataDir . '/.htaccess', "Require all denied\n");
    $CFG = ['dsn' => 'sqlite:' . $dataDir . '/truco.sqlite'];
}

const ROOM_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const STALE_SECONDS = 25; // sin consultas por este tiempo = rival desconectado

function out(array $data, int $code = 200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400): void { out(['error' => $msg], $code); }

function db(): PDO {
    static $pdo = null; global $CFG;
    if ($pdo) return $pdo;
    $pdo = new PDO($CFG['dsn'], $CFG['user'] ?? null, $CFG['pass'] ?? null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $isMysql = str_starts_with($CFG['dsn'], 'mysql');
    if (!$isMysql) { $pdo->exec('PRAGMA journal_mode=WAL'); $pdo->exec('PRAGMA busy_timeout=4000'); }
    $pdo->exec($isMysql
        ? "CREATE TABLE IF NOT EXISTS truco_rooms (
             code VARCHAR(8) PRIMARY KEY, state MEDIUMTEXT NOT NULL, version INT NOT NULL DEFAULT 0,
             tok0 CHAR(32) NOT NULL, tok1 CHAR(32) NULL, name0 VARCHAR(24) NOT NULL, name1 VARCHAR(24) NULL,
             seen0 INT NOT NULL DEFAULT 0, seen1 INT NOT NULL DEFAULT 0, updated INT NOT NULL, INDEX(updated)
           ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        : "CREATE TABLE IF NOT EXISTS truco_rooms (
             code TEXT PRIMARY KEY, state TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 0,
             tok0 TEXT NOT NULL, tok1 TEXT NULL, name0 TEXT NOT NULL, name1 TEXT NULL,
             seen0 INTEGER NOT NULL DEFAULT 0, seen1 INTEGER NOT NULL DEFAULT 0, updated INTEGER NOT NULL)");
    return $pdo;
}
function is_mysql(): bool { global $CFG; return str_starts_with($CFG['dsn'], 'mysql'); }
function begin(): void { is_mysql() ? db()->beginTransaction() : db()->exec('BEGIN IMMEDIATE'); }
function commit(): void { is_mysql() ? db()->commit() : db()->exec('COMMIT'); }
function rollback(): void { try { is_mysql() ? db()->rollBack() : db()->exec('ROLLBACK'); } catch (Throwable $e) {} }

function load_room(string $code, bool $lock): ?array {
    $st = db()->prepare('SELECT * FROM truco_rooms WHERE code = ?' . ($lock && is_mysql() ? ' FOR UPDATE' : ''));
    $st->execute([$code]);
    $r = $st->fetch();
    return $r ?: null;
}
function save_room(array $r): void {
    $st = db()->prepare('UPDATE truco_rooms SET state=?, version=?, tok1=?, name1=?, seen0=?, seen1=?, updated=? WHERE code=?');
    $st->execute([$r['state'], $r['version'], $r['tok1'], $r['name1'], $r['seen0'], $r['seen1'], time(), $r['code']]);
}
function seat_of(array $r, string $token): int {
    if ($token !== '' && hash_equals($r['tok0'], $token)) return 0;
    if ($token !== '' && $r['tok1'] && hash_equals($r['tok1'], $token)) return 1;
    fail('No sos parte de esta sala', 403);
}
function clean_name($s): string {
    $s = trim(preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string)$s));
    $s = mb_substr($s, 0, 16);
    return $s === '' ? 'Jugador' : $s;
}
function clean_code($s): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$s)); }
function new_code(): string { $c = ''; for ($i = 0; $i < 5; $i++) $c .= ROOM_ALPHABET[random_int(0, strlen(ROOM_ALPHABET) - 1)]; return $c; }

function view_for(array $r, int $seat): array {
    $G = json_decode($r['state'], true);
    $v = t_view($G, $seat);
    $now = time();
    $v['version'] = (int)$r['version'];
    $v['seat'] = $seat;
    $v['room'] = $r['code'];
    $v['names'] = $seat === 0 ? [$r['name0'], $r['name1']] : [$r['name1'], $r['name0']];
    $v['waiting'] = !$r['tok1'];
    $oppSeen = (int)($seat === 0 ? $r['seen1'] : $r['seen0']);
    $v['oppOnline'] = $r['tok1'] ? ($now - $oppSeen < STALE_SECONDS) : false;
    if (isset($G['S'])) {
        $me = $seat;
        $v['turn'] = t_live($G) ? ((t_turn($G) + $seat) % 2) : null;
        $v['can'] = [
            'envido' => t_can_envido($G, $me),
            'truco' => t_can_call_truco($G, $me),
        ];
    }
    return $v;
}

$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];

try {
    if ($a === 'skins') {
        require_once __DIR__ . '/lib/skins.php';
        $preview = false;
        if (!empty($_COOKIE['truco_admin'])) { session_name('truco_admin'); session_start(['read_and_close' => true]); $preview = !empty($_SESSION['ok']); }
        header('Cache-Control: ' . ($preview ? 'no-store' : 'public, max-age=60'));
        out(['skins' => skins_public($preview)]);
    }
    if ($a === 'create') {
        $target = (int)($in['target'] ?? 15) === 30 ? 30 : 15;
        $name = clean_name($in['name'] ?? '');
        if (random_int(1, 50) === 1) db()->prepare('DELETE FROM truco_rooms WHERE updated < ?')->execute([time() - 3 * 86400]);
        $G = t_new_game($target);
        $tok = bin2hex(random_bytes(16));
        for ($try = 0; $try < 5; $try++) {
            $code = new_code();
            try {
                db()->prepare('INSERT INTO truco_rooms (code, state, version, tok0, name0, seen0, updated) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$code, json_encode($G, JSON_UNESCAPED_UNICODE), 1, $tok, $name, time(), time()]);
                $r = load_room($code, false);
                out(['room' => $code, 'token' => $tok, 'view' => view_for($r, 0)]);
            } catch (PDOException $e) { /* código repetido: probar otro */ }
        }
        fail('No se pudo crear la sala', 500);
    }

    $code = clean_code($in['room'] ?? $_GET['room'] ?? '');
    if ($code === '') fail('Falta el código de sala');

    if ($a === 'join') {
        begin();
        $r = load_room($code, true);
        if (!$r) { rollback(); fail('Esa sala no existe', 404); }
        $tok = (string)($in['token'] ?? '');
        if ($tok !== '' && (hash_equals($r['tok0'], $tok) || ($r['tok1'] && hash_equals($r['tok1'], $tok)))) {
            commit(); $seat = hash_equals($r['tok0'], $tok) ? 0 : 1;
            out(['room' => $code, 'token' => $tok, 'view' => view_for($r, $seat)]);
        }
        if ($r['tok1']) { rollback(); fail('La sala ya está completa', 409); }
        $G = json_decode($r['state'], true);
        $r['tok1'] = bin2hex(random_bytes(16));
        $r['name1'] = clean_name($in['name'] ?? '');
        $r['seen1'] = time();
        t_event($G, null, 'joined', []);
        t_new_hand($G);
        $r['state'] = json_encode($G, JSON_UNESCAPED_UNICODE);
        $r['version']++;
        save_room($r); commit();
        out(['room' => $code, 'token' => $r['tok1'], 'view' => view_for($r, 1)]);
    }

    $tok = (string)($in['token'] ?? $_GET['token'] ?? '');

    if ($a === 'state') {
        $r = load_room($code, false);
        if (!$r) fail('Esa sala no existe', 404);
        $seat = seat_of($r, $tok);
        $G = json_decode($r['state'], true);
        $needNext = isset($G['S']) && $G['S']['over'] && !$G['over'];
        $needSeen = time() - (int)$r['seen' . $seat] >= 5;
        if ($needNext || $needSeen) {
            begin();
            $r = load_room($code, true);
            $r['seen' . $seat] = time();
            $G = json_decode($r['state'], true);
            if (t_maybe_next($G)) { $r['state'] = json_encode($G, JSON_UNESCAPED_UNICODE); $r['version']++; }
            save_room($r); commit();
        }
        $since = (int)($_GET['since'] ?? 0);
        $v = view_for($r, $seat);
        if ($since === (int)$r['version']) out(['same' => true, 'version' => $v['version'], 'oppOnline' => $v['oppOnline']]);
        out(['view' => $v]);
    }

    if ($a === 'act') {
        begin();
        $r = load_room($code, true);
        if (!$r) { rollback(); fail('Esa sala no existe', 404); }
        $seat = seat_of($r, $tok);
        $G = json_decode($r['state'], true);
        if (!isset($G['S'])) { rollback(); fail('Todavía no llegó tu rival'); }
        try { t_apply($G, $seat, (array)($in['action'] ?? [])); }
        catch (TrucoError $e) { rollback(); out(['error' => $e->getMessage(), 'view' => view_for($r, $seat)], 409); }
        $r['state'] = json_encode($G, JSON_UNESCAPED_UNICODE);
        $r['version']++;
        $r['seen' . $seat] = time();
        save_room($r); commit();
        out(['view' => view_for($r, $seat)]);
    }

    fail('Acción desconocida', 404);
} catch (PDOException $e) {
    rollback();
    error_log('truco api: ' . $e->getMessage());
    fail('Error de base de datos', 500);
}
