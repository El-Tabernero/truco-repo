<?php
/**
 * Identidad, sesiones, progreso y ranking semanal.
 *
 * Invitado: se crea una fila kind='guest' y una sesión. Al registrarse, la MISMA fila
 * pasa a kind='user', conservando victorias, racha y cosméticos.
 * Ranking: solo kind='user', por puntos semanales.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/cosmetics.php';

class PlayerError extends Exception {}

const PLAYER_SESSION_DAYS = 30;
const WEEK_WIN_POINTS = 3;
const WEEK_MIN_GAMES = 5;
const ONLINE_SECONDS = 25;

function player_uuid(): string { return bin2hex(random_bytes(16)); }

function player_week_key(): string {
    $d = new DateTime('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
    return $d->format('o-\WW');
}

function player_session_create(string $playerId): string {
    $token = bin2hex(random_bytes(24));
    $hash = hash('sha256', $token);
    $now = time();
    db()->prepare('DELETE FROM truco_sessions WHERE expires < ?')->execute([$now]);
    db()->prepare('INSERT INTO truco_sessions (token_hash, player_id, created, expires) VALUES (?,?,?,?)')
        ->execute([$hash, $playerId, $now, $now + 86400 * PLAYER_SESSION_DAYS]);
    return $token;
}

function player_by_token(string $token): ?array {
    if ($token === '') return null;
    $st = db()->prepare('SELECT p.* FROM truco_sessions s JOIN truco_players p ON p.id = s.player_id WHERE s.token_hash = ? AND s.expires > ?');
    $st->execute([hash('sha256', $token), time()]);
    $p = $st->fetch();
    return $p ?: null;
}

function player_by_id(string $id): ?array {
    if ($id === '') return null;
    $st = db()->prepare('SELECT * FROM truco_players WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    return $p ?: null;
}

function player_touch(array $p): void {
    $st = db()->prepare('UPDATE truco_players SET last_seen = ? WHERE id = ?');
    $st->execute([time(), $p['id']]);
}

function player_display(array $p): string {
    $n = trim((string)($p['username'] ?? ''));
    if ($n !== '') return $n;
    $n = trim((string)($p['display_name'] ?? ''));
    return $n !== '' ? $n : 'Jugador';
}

function player_guest_create(): array {
    for ($try = 0; $try < 5; $try++) {
        $id = player_uuid();
        $name = 'Invitado-' . strtoupper(substr($id, 0, 4));
        $now = time();
        try {
            db()->prepare('INSERT INTO truco_players
                (id, kind, username, email, pass_hash, display_name, created, last_seen, owned, equipped, week_key)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $id, 'guest', null, null, null, $name, $now, $now,
                    '[]', json_encode(cosmetics_defaults(), JSON_UNESCAPED_UNICODE), player_week_key(),
                ]);
            $p = player_by_id($id);
            if (!$p) throw new RuntimeException('No se pudo crear el invitado');
            return ['token' => player_session_create($id), 'player' => $p];
        } catch (PDOException $e) {
            // colisión de id: reintentar
        }
    }
    throw new PlayerError('No se pudo crear el perfil de invitado', 500);
}

function player_public(array $p): array {
    $week = player_week_key();
    $sameWeek = ((string)($p['week_key'] ?? '') === $week);
    $weekPoints = $sameWeek ? (int)$p['week_points'] : 0;
    $weekWins = $sameWeek ? (int)$p['week_wins'] : 0;
    $weekGames = $sameWeek ? (int)$p['week_games'] : 0;
    $isUser = ($p['kind'] ?? 'guest') === 'user';
    return [
        'id' => $p['id'],
        'kind' => $p['kind'],
        'username' => $p['username'] ?: null,
        'email' => $p['email'] ?: null,
        'display_name' => $p['display_name'],
        'wins' => (int)$p['wins'],
        'losses' => (int)$p['losses'],
        'streak' => (int)$p['streak'],
        'best_streak' => (int)$p['best_streak'],
        'week' => ['key' => $week, 'points' => $weekPoints, 'wins' => $weekWins, 'games' => $weekGames],
        'rank' => $isUser ? player_week_rank($p) : null,
        'equipped' => cosmetics_equipped_ids($p),
        'equipped_values' => cosmetics_equipped_values($p),
        'cosmetics' => cosmetics_status($p),
    ];
}

function player_validate_username(string $u): string {
    $u = trim($u);
    if (!preg_match('/^[A-Za-z0-9_]{3,16}$/', $u)) {
        throw new PlayerError('El usuario debe tener 3 a 16 letras, números o guión bajo', 422);
    }
    $reserved = ['admin', 'root', 'soporte', 'truco', 'sistema', 'moderador'];
    if (in_array(strtolower($u), $reserved, true)) {
        throw new PlayerError('Ese nombre de usuario no está disponible', 409);
    }
    return $u;
}

function player_validate_email(string $e): ?string {
    $e = strtolower(trim($e));
    if ($e === '') return null;
    if (strlen($e) > 120 || !filter_var($e, FILTER_VALIDATE_EMAIL)) {
        throw new PlayerError('El email no es válido', 422);
    }
    return $e;
}

function player_validate_password(string $pass): string {
    if (strlen($pass) < 6) throw new PlayerError('La contraseña debe tener al menos 6 caracteres', 422);
    if (strlen($pass) > 200) throw new PlayerError('La contraseña es demasiado larga', 422);
    return $pass;
}

function player_register(string $token, string $username, string $email, string $pass): array {
    $p = player_by_token($token);
    if (!$p) throw new PlayerError('Tu sesión venció. Recargá la página.', 401);
    if (($p['kind'] ?? 'guest') === 'user') throw new PlayerError('Ya tenés una cuenta con este perfil', 409);

    $username = player_validate_username($username);
    $email = player_validate_email($email);
    $pass = player_validate_password($pass);

    $st = db()->prepare('SELECT id FROM truco_players WHERE LOWER(username) = LOWER(?) AND id <> ?');
    $st->execute([$username, $p['id']]);
    if ($st->fetch()) throw new PlayerError('Ese usuario ya está en uso', 409);

    if ($email !== null) {
        $st = db()->prepare('SELECT id FROM truco_players WHERE LOWER(email) = LOWER(?) AND id <> ?');
        $st->execute([$email, $p['id']]);
        if ($st->fetch()) throw new PlayerError('Ese email ya está en uso', 409);
    }

    db()->prepare('UPDATE truco_players SET kind = ?, username = ?, email = ?, pass_hash = ?, display_name = ?, last_seen = ? WHERE id = ?')
        ->execute(['user', $username, $email, password_hash($pass, PASSWORD_DEFAULT), $username, time(), $p['id']]);

    $fresh = player_by_id($p['id']);
    if (!$fresh) throw new PlayerError('No se pudo actualizar el perfil', 500);
    return $fresh;
}

function player_login(string $login, string $pass): array {
    $login = trim($login);
    $st = db()->prepare('SELECT * FROM truco_players WHERE kind = ? AND (LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?))');
    $st->execute(['user', $login, $login]);
    $p = $st->fetch();
    if (!$p || empty($p['pass_hash']) || !password_verify($pass, $p['pass_hash'])) {
        sleep(1);
        throw new PlayerError('Usuario o contraseña incorrectos', 401);
    }
    player_touch($p);
    return ['token' => player_session_create($p['id']), 'player' => $p];
}

function player_logout(string $token): void {
    if ($token === '') return;
    db()->prepare('DELETE FROM truco_sessions WHERE token_hash = ?')->execute([hash('sha256', $token)]);
}

function player_equip(array $p, string $slot, string $id): array {
    [$ok, $msg] = cosmetics_can_equip($p, $slot, $id);
    if (!$ok) throw new PlayerError((string)$msg, 409);
    $eq = cosmetics_equipped_ids($p);
    $eq[$slot] = $id;
    db()->prepare('UPDATE truco_players SET equipped = ?, last_seen = ? WHERE id = ?')
        ->execute([json_encode($eq, JSON_UNESCAPED_UNICODE), time(), $p['id']]);
    $fresh = player_by_id($p['id']);
    if (!$fresh) throw new PlayerError('No se pudo guardar el cosmético', 500);
    return $fresh;
}

function player_record_online_result(array $p, bool $won): void {
    $week = player_week_key();
    $sameWeek = ((string)($p['week_key'] ?? '') === $week);
    $weekPoints = $sameWeek ? (int)$p['week_points'] : 0;
    $weekWins = $sameWeek ? (int)$p['week_wins'] : 0;
    $weekGames = $sameWeek ? (int)$p['week_games'] : 0;

    $streak = $won ? (int)$p['streak'] + 1 : 0;
    $best = max((int)$p['best_streak'], $streak);
    $wins = (int)$p['wins'] + ($won ? 1 : 0);
    $losses = (int)$p['losses'] + ($won ? 0 : 1);
    $weekGames++;
    if ($won) { $weekWins++; $weekPoints += WEEK_WIN_POINTS; }

    db()->prepare('UPDATE truco_players SET wins = ?, losses = ?, streak = ?, best_streak = ?,
        week_key = ?, week_points = ?, week_wins = ?, week_games = ?, last_seen = ? WHERE id = ?')
        ->execute([$wins, $losses, $streak, $best, $week, $weekPoints, $weekWins, $weekGames, time(), $p['id']]);

    $sql = is_mysql()
        ? 'INSERT INTO truco_weekly (week, player_id, points, wins, games, best_streak) VALUES (?,?,?,?,?,?)
           ON DUPLICATE KEY UPDATE points = VALUES(points), wins = VALUES(wins), games = VALUES(games),
           best_streak = GREATEST(best_streak, VALUES(best_streak))'
        : 'INSERT INTO truco_weekly (week, player_id, points, wins, games, best_streak) VALUES (?,?,?,?,?,?)
           ON CONFLICT(week, player_id) DO UPDATE SET points = excluded.points, wins = excluded.wins,
           games = excluded.games, best_streak = MAX(best_streak, excluded.best_streak)';
    db()->prepare($sql)->execute([$week, $p['id'], $weekPoints, $weekWins, $weekGames, $best]);
}

function player_week_rank(array $p): ?int {
    if (($p['kind'] ?? 'guest') !== 'user') return null;
    $week = player_week_key();
    if ((string)($p['week_key'] ?? '') !== $week || (int)$p['week_games'] < WEEK_MIN_GAMES) return null;
    $st = db()->prepare('SELECT COUNT(*) + 1 FROM truco_players WHERE kind = ? AND week_key = ? AND week_games >= ? AND week_points > ?');
    $st->execute(['user', $week, WEEK_MIN_GAMES, (int)$p['week_points']]);
    return (int)$st->fetchColumn();
}

function player_weekly_board(): array {
    $week = player_week_key();
    $st = db()->prepare('SELECT id, username, display_name, week_points, week_wins, week_games, best_streak, last_seen
        FROM truco_players WHERE kind = ? AND week_key = ? AND week_games >= ?
        ORDER BY week_points DESC, best_streak DESC, week_wins DESC, username ASC LIMIT 50');
    $st->execute(['user', $week, WEEK_MIN_GAMES]);
    $rows = $st->fetchAll();
    $out = [];
    $rank = 0;
    foreach ($rows as $r) {
        $rank++;
        $out[] = [
            'rank' => $rank,
            'username' => $r['username'],
            'display_name' => $r['display_name'],
            'points' => (int)$r['week_points'],
            'wins' => (int)$r['week_wins'],
            'games' => (int)$r['week_games'],
            'best_streak' => (int)$r['best_streak'],
            'online' => (time() - (int)$r['last_seen']) < ONLINE_SECONDS,
        ];
    }
    return $out;
}

function player_search(array $me, string $q): array {
    if (($me['kind'] ?? 'guest') !== 'user') throw new PlayerError('Creá tu cuenta para buscar amigos', 403);
    $q = trim($q);
    if ($q === '') return [];
    if (strlen($q) > 24) $q = substr($q, 0, 24);
    $st = db()->prepare('SELECT id, username, display_name, last_seen, wins, week_key, week_points, week_games
        FROM truco_players WHERE kind = ? AND username LIKE ? AND id <> ? ORDER BY username ASC LIMIT 10');
    $st->execute(['user', $q . '%', $me['id']]);
    $week = player_week_key();
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = [
            'username' => $r['username'],
            'display_name' => $r['display_name'],
            'online' => (time() - (int)$r['last_seen']) < ONLINE_SECONDS,
            'wins' => (int)$r['wins'],
            'week_points' => ((string)$r['week_key'] === $week) ? (int)$r['week_points'] : 0,
            'week_games' => ((string)$r['week_key'] === $week) ? (int)$r['week_games'] : 0,
        ];
    }
    return $out;
}
