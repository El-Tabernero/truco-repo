<?php
/**
 * API del truco online.
 *
 * Salas: create, join, state, act.
 * Perfil: guest, profile, register, login, logout, equip, ranking, search, store.
 * Social: match (cola 1v1), challenge/inbox/challengeAccept/challengeDecline.
 *
 * Todo corre en hosting compartido: PHP 8 + MySQL (o SQLite para local), sin WebSockets.
 */
declare(strict_types=1);
require __DIR__ . '/lib/truco.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/players.php';

const ROOM_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const STALE_SECONDS = 25; // sin consultas por este tiempo = rival desconectado
const CHALLENGE_SECONDS = 120;

function out(array $data, int $code = 200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400): void { out(['error' => $msg], $code); }

function load_room(string $code, bool $lock): ?array {
    $st = db()->prepare('SELECT * FROM truco_rooms WHERE code = ?' . ($lock && is_mysql() ? ' FOR UPDATE' : ''));
    $st->execute([$code]);
    $r = $st->fetch();
    return $r ?: null;
}
function save_room(array $r): void {
    $st = db()->prepare('UPDATE truco_rooms SET state=?, version=?, tok1=?, name1=?, pid1=?, seen0=?, seen1=?, updated=? WHERE code=?');
    $st->execute([$r['state'], $r['version'], $r['tok1'], $r['name1'], $r['pid1'], $r['seen0'], $r['seen1'], time(), $r['code']]);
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

function player_req(string $token): array {
    $p = player_by_token($token);
    if (!$p) throw new PlayerError('Tu sesión venció. Recargá la página.', 401);
    return $p;
}
function player_opt(string $token): ?array {
    return $token !== '' ? player_by_token($token) : null;
}
function room_player_name(?array $p, $input): string {
    $raw = trim((string)$input);
    if ($raw === '') $raw = $p ? player_display($p) : 'Jugador';
    return clean_name($raw);
}

/** Inserta una sala. $seats = [['pid'=>?, 'name'=>string, 'cosm'=>array], ...]. */
function room_insert(array $G, array $seats): array {
    $tok0 = bin2hex(random_bytes(16));
    $tok1 = isset($seats[1]) ? bin2hex(random_bytes(16)) : null;
    $name0 = clean_name($seats[0]['name'] ?? 'Jugador');
    $name1 = isset($seats[1]) ? clean_name($seats[1]['name'] ?? 'Jugador') : null;
    $pid0 = $seats[0]['pid'] ?? null;
    $pid1 = $seats[1]['pid'] ?? null;
    $G['cosm'] = [
        $seats[0]['cosm'] ?? cosmetics_default_values(),
        isset($seats[1]) ? ($seats[1]['cosm'] ?? cosmetics_default_values()) : null,
    ];
    $version = isset($seats[1]) ? 2 : 1;
    $state = json_encode($G, JSON_UNESCAPED_UNICODE);
    $now = time();
    for ($try = 0; $try < 5; $try++) {
        $code = new_code();
        try {
            db()->prepare('INSERT INTO truco_rooms
                (code, state, version, tok0, tok1, name0, name1, pid0, pid1, seen0, seen1, updated, created)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$code, $state, $version, $tok0, $tok1, $name0, $name1, $pid0, $pid1, $now, $now, $now, $now]);
            return ['room' => $code, 'tok0' => $tok0, 'tok1' => $tok1, 'G' => $G];
        } catch (PDOException $e) {
            // código repetido: probar otro
        }
    }
    throw new PlayerError('No se pudo crear la sala', 500);
}

/** Agrega al asiento 1 de una sala existente y reparte. */
function room_add_player(array $r, ?array $p, string $name): array {
    $G = json_decode($r['state'], true);
    if (!is_array($G)) throw new PlayerError('Sala inválida', 500);
    $cosm = is_array($G['cosm'] ?? null) ? $G['cosm'] : [cosmetics_default_values(), null];
    $r['tok1'] = bin2hex(random_bytes(16));
    $r['name1'] = clean_name($name);
    $r['pid1'] = $p['id'] ?? null;
    $r['seen1'] = time();
    $cosm[1] = $p ? cosmetics_equipped_values($p) : cosmetics_default_values();
    $G['cosm'] = $cosm;
    t_event($G, null, 'joined', []);
    t_new_hand($G);
    $r['state'] = json_encode($G, JSON_UNESCAPED_UNICODE);
    $r['version']++;
    save_room($r);
    return $r;
}

function view_for(array $r, int $seat, ?array $G = null): array {
    if ($G === null) $G = json_decode($r['state'], true);
    $v = t_view($G, $seat);
    $now = time();
    $v['version'] = (int)$r['version'];
    $v['seat'] = $seat;
    $v['room'] = $r['code'];
    $v['names'] = $seat === 0 ? [$r['name0'], $r['name1']] : [$r['name1'], $r['name0']];
    $v['waiting'] = !$r['tok1'];
    $oppSeen = (int)($seat === 0 ? $r['seen1'] : $r['seen0']);
    $v['oppOnline'] = $r['tok1'] ? ($now - $oppSeen < STALE_SECONDS) : false;

    $cosm = is_array($G['cosm'] ?? null) ? $G['cosm'] : [];
    $c0 = is_array($cosm[0] ?? null) ? $cosm[0] : cosmetics_default_values();
    $c1 = is_array($cosm[1] ?? null) ? $cosm[1] : cosmetics_default_values();
    $v['cosmetics'] = $seat === 0 ? [$c0, $c1] : [$c1, $c0];

    if (isset($G['S'])) {
        $v['turn'] = t_live($G) ? ((t_turn($G) + $seat) % 2) : null;
        $v['can'] = [
            'envido' => t_can_envido($G, $seat),
            'truco' => t_can_call_truco($G, $seat),
        ];
    }
    return $v;
}

function record_room_result(array $r, ?int $winner): void {
    if ($winner === null) return;
    foreach ([0, 1] as $seat) {
        $pid = (string)($seat === 0 ? ($r['pid0'] ?? '') : ($r['pid1'] ?? ''));
        if ($pid === '') continue;
        $p = player_by_id($pid);
        if ($p) player_record_online_result($p, $seat === $winner);
    }
}

/* ---------- cola de partida ---------- */
function queue_join(array $p, int $target): void {
    $target = $target === 30 ? 30 : 15;
    db()->prepare('DELETE FROM truco_queue WHERE player_id = ?')->execute([$p['id']]);
    db()->prepare('DELETE FROM truco_queue WHERE status = ? AND joined_at < ?')->execute(['waiting', time() - 180]);
    db()->prepare('INSERT INTO truco_queue (player_id, target, joined_at, status, room) VALUES (?,?,?,?,NULL)')
        ->execute([$p['id'], $target, time(), 'waiting']);
}

function queue_poll(array $p): array {
    begin();
    try {
        $st = db()->prepare('SELECT * FROM truco_queue WHERE player_id = ?' . (is_mysql() ? ' FOR UPDATE' : ''));
        $st->execute([$p['id']]);
        $row = $st->fetch();
        if (!$row) { commit(); return ['status' => 'none']; }

        if ($row['status'] === 'matched' && $row['room']) {
            $r = load_room((string)$row['room'], false);
            db()->prepare('DELETE FROM truco_queue WHERE player_id = ?')->execute([$p['id']]);
            if (!$r) { commit(); return ['status' => 'none']; }
            $seat = ((string)($r['pid0'] ?? '') === $p['id']) ? 0 : 1;
            $token = $seat === 0 ? $r['tok0'] : (string)($r['tok1'] ?? '');
            if ($token === '') { commit(); return ['status' => 'none']; }
            $v = view_for($r, $seat);
            commit();
            return ['status' => 'matched', 'room' => $r['code'], 'token' => $token, 'view' => $v];
        }

        $st = db()->prepare('SELECT * FROM truco_queue WHERE status = ? AND target = ? AND player_id <> ? ORDER BY joined_at ASC LIMIT 1'
            . (is_mysql() ? ' FOR UPDATE' : ''));
        $st->execute(['waiting', (int)$row['target'], $p['id']]);
        $other = $st->fetch();
        if ($other) {
            $p0 = player_by_id($p['id']);
            $p1 = player_by_id((string)$other['player_id']);
            if ($p0 && $p1) {
                $G = t_new_game((int)$row['target']);
                t_event($G, null, 'joined', []);
                t_new_hand($G);
                $res = room_insert($G, [
                    ['pid' => $p0['id'], 'name' => player_display($p0), 'cosm' => cosmetics_equipped_values($p0)],
                    ['pid' => $p1['id'], 'name' => player_display($p1), 'cosm' => cosmetics_equipped_values($p1)],
                ]);
                db()->prepare('UPDATE truco_queue SET status = ?, room = ? WHERE player_id IN (?,?)')
                    ->execute(['matched', $res['room'], $p['id'], $other['player_id']]);
                $r = load_room($res['room'], false);
                db()->prepare('DELETE FROM truco_queue WHERE player_id = ?')->execute([$p['id']]);
                $v = $r ? view_for($r, 0) : null;
                commit();
                stat_inc('match_made');
                return ['status' => 'matched', 'room' => $res['room'], 'token' => $res['tok0'], 'view' => $v];
            }
        }
        commit();
        return ['status' => 'waiting'];
    } catch (Throwable $e) {
        rollback();
        throw $e;
    }
}

/* ---------- desafíos ---------- */
function challenge_create(array $from, string $toUsername): array {
    if (($from['kind'] ?? 'guest') !== 'user') throw new PlayerError('Creá tu cuenta para desafiar amigos', 403);
    $toUsername = trim($toUsername);
    $st = db()->prepare('SELECT * FROM truco_players WHERE kind = ? AND LOWER(username) = LOWER(?)');
    $st->execute(['user', $toUsername]);
    $to = $st->fetch();
    if (!$to) throw new PlayerError('No encontramos ese usuario', 404);
    if ($to['id'] === $from['id']) throw new PlayerError('No te podés desafiar a vos mismo', 400);

    $now = time();
    db()->prepare('UPDATE truco_challenges SET status = ? WHERE status = ? AND expires <= ?')->execute(['expired', 'pending', $now]);
    $st = db()->prepare('SELECT id FROM truco_challenges WHERE from_id = ? AND to_id = ? AND status = ? AND expires > ?');
    $st->execute([$from['id'], $to['id'], 'pending', $now]);
    if ($st->fetch()) throw new PlayerError('Ya le mandaste un desafío. Esperá que responda.', 409);

    $id = player_uuid();
    db()->prepare('INSERT INTO truco_challenges (id, from_id, to_id, status, room, created, expires) VALUES (?,?,?,?,NULL,?,?)')
        ->execute([$id, $from['id'], $to['id'], 'pending', $now, $now + CHALLENGE_SECONDS]);
    return ['id' => $id, 'username' => $to['username'], 'expires' => $now + CHALLENGE_SECONDS];
}

function challenge_status(array $from, string $id): array {
    $st = db()->prepare('SELECT * FROM truco_challenges WHERE id = ? AND from_id = ?');
    $st->execute([$id, $from['id']]);
    $c = $st->fetch();
    if (!$c) throw new PlayerError('Desafío no encontrado', 404);
    if ($c['status'] === 'pending' && (int)$c['expires'] <= time()) {
        db()->prepare('UPDATE truco_challenges SET status = ? WHERE id = ?')->execute(['expired', $id]);
        $c['status'] = 'expired';
    }
    if ($c['status'] === 'accepted' && $c['room']) {
        $r = load_room((string)$c['room'], false);
        if ($r) {
            $seat = ((string)($r['pid0'] ?? '') === $from['id']) ? 0 : 1;
            $token = $seat === 0 ? $r['tok0'] : (string)($r['tok1'] ?? '');
            if ($token !== '') return ['status' => 'accepted', 'room' => $r['code'], 'token' => $token, 'view' => view_for($r, $seat)];
        }
    }
    return ['status' => $c['status']];
}

function challenge_accept(array $to, string $id): array {
    begin();
    $st = db()->prepare('SELECT * FROM truco_challenges WHERE id = ? AND to_id = ?' . (is_mysql() ? ' FOR UPDATE' : ''));
    $st->execute([$id, $to['id']]);
    $c = $st->fetch();
    if (!$c) throw new PlayerError('Desafío no encontrado', 404);
    if ((int)$c['expires'] <= time() && $c['status'] === 'pending') {
        db()->prepare('UPDATE truco_challenges SET status = ? WHERE id = ?')->execute(['expired', $id]);
        throw new PlayerError('Ese desafío venció', 409);
    }
    if ($c['status'] !== 'pending') throw new PlayerError('Ese desafío ya no está pendiente', 409);

    $from = player_by_id((string)$c['from_id']);
    $toP = player_by_id((string)$c['to_id']);
    if (!$from || !$toP) throw new PlayerError('El jugador ya no existe', 404);

    $G = t_new_game(15);
    t_event($G, null, 'joined', []);
    t_new_hand($G);
    $res = room_insert($G, [
        ['pid' => $from['id'], 'name' => player_display($from), 'cosm' => cosmetics_equipped_values($from)],
        ['pid' => $toP['id'], 'name' => player_display($toP), 'cosm' => cosmetics_equipped_values($toP)],
    ]);
    db()->prepare('UPDATE truco_challenges SET status = ?, room = ? WHERE id = ?')->execute(['accepted', $res['room'], $id]);
    $r = load_room($res['room'], false);
    commit();
    return ['room' => $res['room'], 'token' => $res['tok1'], 'view' => $r ? view_for($r, 1) : null];
}

function challenge_decline(array $to, string $id): void {
    $st = db()->prepare('UPDATE truco_challenges SET status = ? WHERE id = ? AND to_id = ? AND status = ?');
    $st->execute(['declined', $id, $to['id'], 'pending']);
    if ($st->rowCount() === 0) throw new PlayerError('Ese desafío ya no está pendiente', 409);
}

function challenge_cancel(array $from, string $id): void {
    $st = db()->prepare('UPDATE truco_challenges SET status = ? WHERE id = ? AND from_id = ? AND status = ?');
    $st->execute(['cancelled', $id, $from['id'], 'pending']);
}

function inbox_for(array $p): array {
    $now = time();
    db()->prepare('UPDATE truco_challenges SET status = ? WHERE status = ? AND expires <= ?')->execute(['expired', 'pending', $now]);
    $st = db()->prepare('SELECT c.id, c.from_id, c.created, c.expires, p.username AS from_username, p.display_name AS from_name, p.last_seen
        FROM truco_challenges c JOIN truco_players p ON p.id = c.from_id
        WHERE c.to_id = ? AND c.status = ? AND c.expires > ? ORDER BY c.created DESC');
    $st->execute([$p['id'], 'pending', $now]);
    $incoming = [];
    foreach ($st->fetchAll() as $r) {
        $incoming[] = [
            'id' => $r['id'], 'from_username' => $r['from_username'], 'from_name' => $r['from_name'],
            'online' => (time() - (int)$r['last_seen']) < ONLINE_SECONDS, 'expires' => (int)$r['expires'],
        ];
    }
    $st = db()->prepare('SELECT c.id, c.to_id, c.status, c.created, c.expires, p.username AS to_username, p.display_name AS to_name
        FROM truco_challenges c JOIN truco_players p ON p.id = c.to_id
        WHERE c.from_id = ? AND c.status = ? AND c.expires > ? ORDER BY c.created DESC');
    $st->execute([$p['id'], 'pending', $now]);
    $outgoing = [];
    foreach ($st->fetchAll() as $r) {
        $outgoing[] = [
            'id' => $r['id'], 'to_username' => $r['to_username'], 'to_name' => $r['to_name'],
            'status' => $r['status'], 'expires' => (int)$r['expires'],
        ];
    }
    return ['incoming' => $incoming, 'outgoing' => $outgoing];
}

/* ---------- request ---------- */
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
    if ($a === 'track') {
        $e = (string)($_GET['e'] ?? '');
        if (preg_match('/^(visit|bot_start|bot_end|install|voice_on|skin:[a-z0-9-]{1,40})$/', $e)) stat_inc($e);
        http_response_code(204); exit;
    }

    /* ---------- identidad ---------- */
    if ($a === 'guest') {
        $g = player_guest_create();
        out(['token' => $g['token'], 'profile' => player_public($g['player'])]);
    }
    if ($a === 'profile') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        out(['profile' => player_public($p)]);
    }
    if ($a === 'register') {
        $p = player_register(
            (string)($in['ptoken'] ?? ''),
            (string)($in['username'] ?? ''),
            (string)($in['email'] ?? ''),
            (string)($in['pass'] ?? '')
        );
        stat_inc('player_register');
        out(['profile' => player_public($p)]);
    }
    if ($a === 'login') {
        $r = player_login((string)($in['login'] ?? ''), (string)($in['pass'] ?? ''));
        out(['token' => $r['token'], 'profile' => player_public($r['player'])]);
    }
    if ($a === 'logout') {
        player_logout((string)($in['ptoken'] ?? ''));
        out(['ok' => true]);
    }
    if ($a === 'equip') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        $p = player_equip($p, (string)($in['slot'] ?? ''), (string)($in['id'] ?? ''));
        out(['profile' => player_public($p)]);
    }
    if ($a === 'ranking') {
        $rows = player_weekly_board();
        $pt = (string)($_GET['ptoken'] ?? '');
        $me = $pt !== '' ? player_by_token($pt) : null;
        $meOut = null;
        if ($me && ($me['kind'] ?? 'guest') === 'user') {
            $meOut = [
                'username' => $me['username'],
                'points' => (int)$me['week_points'],
                'games' => (int)$me['week_games'],
                'rank' => player_week_rank($me),
            ];
        }
        out(['week' => player_week_key(), 'rows' => $rows, 'me' => $meOut]);
    }
    if ($a === 'search') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        out(['results' => player_search($p, (string)($in['q'] ?? ''))]);
    }
    if ($a === 'store') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        $items = array_values(array_filter(cosmetics_status($p), fn($c) => !empty($c['premium'])));
        out(['items' => $items, 'payments' => false]);
    }
    if ($a === 'buy') {
        player_req((string)($in['ptoken'] ?? ''));
        fail('Los pagos todavía no están habilitados. Pronto vas a poder comprar cosméticos.', 501);
    }

    /* ---------- matchmaking ---------- */
    if ($a === 'match') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        $action = (string)($in['action'] ?? 'poll');
        if ($action === 'join') {
            queue_join($p, (int)($in['target'] ?? 15));
            out(['status' => 'waiting']);
        }
        if ($action === 'cancel') {
            db()->prepare('DELETE FROM truco_queue WHERE player_id = ? AND status = ?')->execute([$p['id'], 'waiting']);
            out(['status' => 'cancelled']);
        }
        out(queue_poll($p));
    }

    /* ---------- desafíos ---------- */
    if ($a === 'challenge') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        $c = challenge_create($p, (string)($in['to'] ?? ''));
        stat_inc('challenge');
        out(['challenge' => $c]);
    }
    if ($a === 'challengeStatus') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        out(challenge_status($p, (string)($in['id'] ?? '')));
    }
    if ($a === 'challengeAccept') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        out(challenge_accept($p, (string)($in['id'] ?? '')));
    }
    if ($a === 'challengeDecline') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        challenge_decline($p, (string)($in['id'] ?? ''));
        out(['ok' => true]);
    }
    if ($a === 'challengeCancel') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        challenge_cancel($p, (string)($in['id'] ?? ''));
        out(['ok' => true]);
    }
    if ($a === 'inbox') {
        $p = player_req((string)($in['ptoken'] ?? ''));
        player_touch($p);
        out(inbox_for($p));
    }

    /* ---------- salas ---------- */
    if ($a === 'create') {
        $target = (int)($in['target'] ?? 15) === 30 ? 30 : 15;
        $p = player_opt((string)($in['ptoken'] ?? ''));
        $name = room_player_name($p, $in['name'] ?? '');
        if (random_int(1, 50) === 1) db()->prepare('DELETE FROM truco_rooms WHERE updated < ?')->execute([time() - 3 * 86400]);
        $G = t_new_game($target);
        $res = room_insert($G, [[
            'pid' => $p['id'] ?? null,
            'name' => $name,
            'cosm' => $p ? cosmetics_equipped_values($p) : cosmetics_default_values(),
        ]]);
        if ($p) player_touch($p);
        stat_inc('room_created');
        $r = load_room($res['room'], false);
        out(['room' => $res['room'], 'token' => $res['tok0'], 'view' => view_for($r, 0)]);
    }

    $code = clean_code($in['room'] ?? $_GET['room'] ?? '');
    if ($code === '') fail('Falta el código de sala');

    if ($a === 'join') {
        $p = player_opt((string)($in['ptoken'] ?? ''));
        begin();
        $r = load_room($code, true);
        if (!$r) { rollback(); fail('Esa sala no existe', 404); }
        $tok = (string)($in['token'] ?? '');
        if ($tok !== '' && (hash_equals($r['tok0'], $tok) || ($r['tok1'] && hash_equals($r['tok1'], $tok)))) {
            commit();
            $seat = hash_equals($r['tok0'], $tok) ? 0 : 1;
            out(['room' => $code, 'token' => $tok, 'view' => view_for($r, $seat)]);
        }
        if ($p) {
            if ((string)($r['pid0'] ?? '') === $p['id']) {
                commit();
                out(['room' => $code, 'token' => $r['tok0'], 'view' => view_for($r, 0)]);
            }
            if ((string)($r['pid1'] ?? '') === $p['id'] && !empty($r['tok1'])) {
                commit();
                out(['room' => $code, 'token' => $r['tok1'], 'view' => view_for($r, 1)]);
            }
        }
        if ($r['tok1']) { rollback(); fail('La sala ya está completa', 409); }
        $name = room_player_name($p, $in['name'] ?? '');
        $r = room_add_player($r, $p, $name);
        commit();
        if ($p) player_touch($p);
        stat_inc('room_joined');
        out(['room' => $code, 'token' => $r['tok1'], 'view' => view_for($r, 1)]);
    }

    $tok = (string)($in['token'] ?? $_GET['token'] ?? '');

    if ($a === 'state') {
        $r = load_room($code, false);
        if (!$r) fail('Esa sala no existe', 404);
        $seat = seat_of($r, $tok);
        $since = (int)($_GET['since'] ?? 0);
        $now = time();
        $needSeen = $now - (int)$r['seen' . $seat] >= 5;
        $G = json_decode($r['state'], true);
        $needNext = isset($G['S']) && $G['S']['over'] && !$G['over'];
        if ($needNext || $needSeen) {
            begin();
            $r = load_room($code, true);
            $r['seen' . $seat] = time();
            $G = json_decode($r['state'], true);
            if (t_maybe_next($G)) { $r['state'] = json_encode($G, JSON_UNESCAPED_UNICODE); $r['version']++; }
            save_room($r); commit();
        }
        $oppSeen = (int)($seat === 0 ? $r['seen1'] : $r['seen0']);
        $oppOnline = $r['tok1'] ? ($now - $oppSeen < STALE_SECONDS) : false;
        if ($since === (int)$r['version']) {
            out(['same' => true, 'version' => (int)$r['version'], 'oppOnline' => $oppOnline]);
        }
        out(['view' => view_for($r, $seat, $G)]);
    }

    if ($a === 'act') {
        begin();
        $r = load_room($code, true);
        if (!$r) { rollback(); fail('Esa sala no existe', 404); }
        $seat = seat_of($r, $tok);
        $G = json_decode($r['state'], true);
        if (!isset($G['S'])) { rollback(); fail('Todavía no llegó tu rival'); }
        $wasOver = $G['over'];
        try { t_apply($G, $seat, (array)($in['action'] ?? [])); }
        catch (TrucoError $e) { rollback(); out(['error' => $e->getMessage(), 'view' => view_for($r, $seat)], 409); }
        $r['state'] = json_encode($G, JSON_UNESCAPED_UNICODE);
        $r['version']++;
        $r['seen' . $seat] = time();
        save_room($r); commit();
        if (!$wasOver && $G['over']) {
            stat_inc('online_end');
            try { record_room_result($r, $G['winner'] ?? null); } catch (Throwable $e) { error_log('truco stats: ' . $e->getMessage()); }
        }
        out(['view' => view_for($r, $seat)]);
    }

    fail('Acción desconocida', 404);
} catch (PlayerError $e) {
    rollback();
    fail($e->getMessage(), (int)($e->getCode() ?: 400));
} catch (PDOException $e) {
    rollback();
    error_log('truco api: ' . $e->getMessage());
    fail('Error de base de datos', 500);
}
