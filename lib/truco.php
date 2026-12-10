<?php
/**
 * Motor de reglas del truco (1v1, sin flor). Estado autoritativo del servidor.
 * Es un port directo de las reglas de index.html: cualquier cambio de reglas va en los dos lados.
 * Asientos absolutos: 0 = quien creó la sala, 1 = quien se unió.
 */

const SUITS = ['espada', 'basto', 'oro', 'copa'];
const NUMS = [1, 2, 3, 4, 5, 6, 7, 10, 11, 12];
const TRUCO_NAMES = [2 => 'Truco', 3 => 'Retruco', 4 => 'Vale cuatro'];
const ENV_NAMES = ['E' => 'Envido', 'R' => 'Real envido', 'F' => 'Falta envido'];

class TrucoError extends Exception {}

/* ---------- reglas puras ---------- */
function t_rank(array $c): int {
    if ($c['n'] === 1 && $c['s'] === 'espada') return 14;
    if ($c['n'] === 1 && $c['s'] === 'basto') return 13;
    if ($c['n'] === 7 && $c['s'] === 'espada') return 12;
    if ($c['n'] === 7 && $c['s'] === 'oro') return 11;
    return [3 => 10, 2 => 9, 1 => 8, 12 => 7, 11 => 6, 10 => 5, 7 => 4, 6 => 3, 5 => 2, 4 => 1][$c['n']];
}
function t_ev(int $n): int { return $n >= 10 ? 0 : $n; }
function t_envido_points(array $cards): int {
    $best = 0; $k = count($cards);
    for ($i = 0; $i < $k; $i++) {
        $best = max($best, t_ev($cards[$i]['n']));
        for ($j = $i + 1; $j < $k; $j++)
            if ($cards[$i]['s'] === $cards[$j]['s'])
                $best = max($best, 20 + t_ev($cards[$i]['n']) + t_ev($cards[$j]['n']));
    }
    return $best;
}
function t_env_next(array $calls): array {
    if (in_array('F', $calls, true)) return [];
    $nE = count(array_filter($calls, fn($c) => $c === 'E'));
    $hasR = in_array('R', $calls, true);
    $o = [];
    if (!$hasR && $nE < 2) $o[] = 'E';
    if (!$hasR) $o[] = 'R';
    $o[] = 'F';
    return $o;
}
function t_env_val(string $c): int { return $c === 'E' ? 2 : 3; }
function t_env_rejected(array $calls): int {
    if (count($calls) === 1) return 1;
    $s = 0; foreach (array_slice($calls, 0, -1) as $c) $s += t_env_val($c);
    return $s;
}
function t_env_accepted(array $calls, int $target, array $scores): int {
    if (in_array('F', $calls, true)) return $target - max($scores[0], $scores[1]);
    $s = 0; foreach ($calls as $c) $s += t_env_val($c);
    return $s;
}
/** $r: resultados de bazas (0, 1 o 'p' para parda). Devuelve el asiento ganador o null. */
function t_hand_winner(array $r, int $mano) {
    if (count($r) < 2) return null;
    [$a, $b] = $r; $c = $r[2] ?? null;
    if ($a !== 'p') {
        if ($b === $a || $b === 'p') return $a;
        if (count($r) < 3) return null;
        return $c === 'p' ? $a : $c;
    }
    if ($b !== 'p') return $b;
    if (count($r) < 3) return null;
    return $c === 'p' ? $mano : $c;
}
function t_deck(): array {
    $d = [];
    foreach (SUITS as $s) foreach (NUMS as $n) $d[] = ['n' => $n, 's' => $s];
    for ($i = count($d) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$d[$i], $d[$j]] = [$d[$j], $d[$i]]; }
    return $d;
}

/* ---------- partida ---------- */
function t_new_game(int $target): array {
    return [
        'target' => $target, 'scores' => [0, 0], 'mano' => random_int(0, 1),
        'over' => false, 'winner' => null, 'handNo' => 0, 'events' => [], 'seq' => 0,
        'cosm' => [null, null],
    ];
}
function t_new_hand(array &$G): void {
    $G['mano'] = 1 - $G['mano'];
    $G['handNo']++;
    $d = t_deck();
    $hands = [[], []];
    for ($i = 0; $i < 3; $i++) { $hands[0][] = $d[$i * 2]; $hands[1][] = $d[$i * 2 + 1]; }
    $G['S'] = [
        'hands' => $hands, 'orig' => $hands, 'played' => [[], []], 'results' => [], 'leaders' => [$G['mano']],
        'envido' => ['calls' => [], 'lastCaller' => null, 'done' => false, 'reveal' => null],
        'truco' => ['level' => 1, 'pendingLevel' => null, 'caller' => null, 'lastAccepter' => null],
        'stack' => [], 'over' => false, 'summary' => null, 'ready' => [false, false], 'overAt' => null,
        'emoteAt' => [0, 0],
    ];
    t_event($G, null, 'hand', ['handNo' => $G['handNo'], 'mano' => $G['mano']]);
}
function t_event(array &$G, $p, string $type, array $data = []): void {
    $G['seq']++;
    $G['events'][] = ['seq' => $G['seq'], 'p' => $p, 'type' => $type] + $data;
    if (count($G['events']) > 40) $G['events'] = array_slice($G['events'], -40);
}
function t_pending(array $G) { $st = $G['S']['stack']; return $st ? $st[count($st) - 1] : null; }
function t_live(array $G): bool { return isset($G['S']) && !$G['S']['over'] && !$G['over']; }
function t_turn(array $G): int {
    $p = t_pending($G); if ($p) return $p['to'];
    $S = $G['S']; $b = count($S['results']); $L = $S['leaders'][$b];
    return count($S['played'][$L]) <= $b ? $L : 1 - $L;
}
function t_can_envido(array $G, int $p): bool {
    if (!t_live($G)) return false;
    $S = $G['S'];
    if (count($S['results']) > 0 || count($S['played'][$p]) > 0 || $S['envido']['done'] || $S['envido']['calls']) return false;
    $top = t_pending($G);
    if (!$top) return t_turn($G) === $p && $S['truco']['level'] === 1 && $S['truco']['lastAccepter'] === null;
    return $top['type'] === 'truco' && $top['to'] === $p && $S['truco']['pendingLevel'] === 2;
}
function t_can_call_truco(array $G, int $p): bool {
    if (!t_live($G) || t_pending($G) || t_turn($G) !== $p) return false;
    $t = $G['S']['truco']; if ($t['level'] >= 4) return false;
    return $t['lastAccepter'] === null ? $t['level'] === 1 : $t['lastAccepter'] === $p;
}
function t_add_points(array &$G, int $p, int $n): void {
    $G['scores'][$p] = min($G['target'], $G['scores'][$p] + $n);
    if ($G['scores'][$p] >= $G['target'] && !$G['over']) {
        $G['over'] = true; $G['winner'] = $p; $G['S']['over'] = true;
        t_event($G, $p, 'gameover', ['winner' => $p]);
    }
}
function t_end_hand(array &$G, int $w, int $pts, string $why): void {
    if ($G['over']) return;
    $G['S']['stack'] = []; $G['S']['over'] = true; $G['S']['overAt'] = time();
    t_add_points($G, $w, $pts);
    $G['S']['summary'] = ['w' => $w, 'pts' => $pts, 'why' => $why];
    t_event($G, $w, 'handover', ['pts' => $pts, 'why' => $why]);
}

/* ---------- acciones (lanzan TrucoError si no valen) ---------- */
function t_need(bool $ok, string $msg = 'Eso no vale ahora'): void { if (!$ok) throw new TrucoError($msg); }

function t_call_envido(array &$G, int $p, string $k): void {
    t_need(t_live($G) && isset(ENV_NAMES[$k]));
    $S = &$G['S']; $top = t_pending($G);
    if ($top && $top['type'] === 'envido') {
        t_need($top['to'] === $p && in_array($k, t_env_next($S['envido']['calls']), true));
        $S['envido']['calls'][] = $k; $S['envido']['lastCaller'] = $p;
        $S['stack'][count($S['stack']) - 1]['to'] = 1 - $p;
    } else {
        t_need(t_can_envido($G, $p));
        $S['envido']['calls'][] = $k; $S['envido']['lastCaller'] = $p;
        $S['stack'][] = ['type' => 'envido', 'to' => 1 - $p];
    }
    t_event($G, $p, 'say', ['text' => '¡' . ENV_NAMES[$k] . '!']);
}
function t_respond_envido(array &$G, int $p, bool $yes): void {
    t_need(t_live($G));
    $top = t_pending($G); t_need($top && $top['type'] === 'envido' && $top['to'] === $p);
    $S = &$G['S'];
    array_pop($S['stack']); $S['envido']['done'] = true;
    $calls = $S['envido']['calls']; $caller = $S['envido']['lastCaller'];
    if (!$yes) {
        $pts = t_env_rejected($calls);
        t_event($G, $p, 'say', ['text' => 'No quiero']);
        $S['envido']['reveal'] = ['rejected' => true, 'w' => $caller, 'pts' => $pts];
        t_add_points($G, $caller, $pts);
    } else {
        $e = [t_envido_points($S['orig'][0]), t_envido_points($S['orig'][1])];
        $w = $e[0] === $e[1] ? $G['mano'] : ($e[0] > $e[1] ? 0 : 1);
        $pts = t_env_accepted($calls, $G['target'], $G['scores']);
        $S['envido']['reveal'] = ['e' => $e, 'w' => $w, 'pts' => $pts];
        t_event($G, $p, 'say', ['text' => '¡Quiero!']);
        t_event($G, null, 'envido', ['e' => $e, 'w' => $w, 'pts' => $pts]);
        t_add_points($G, $w, $pts);
    }
}
function t_call_truco(array &$G, int $p): void {
    t_need(t_live($G));
    $S = &$G['S']; $top = t_pending($G); $t = &$S['truco'];
    $slam = $G['cosm'][$p]['slam'] ?? 'basic';
    if ($top && $top['type'] === 'truco') {
        t_need($top['to'] === $p && $t['pendingLevel'] < 4);
        $t['level'] = $t['pendingLevel']; $t['lastAccepter'] = $p; $t['pendingLevel'] = $t['level'] + 1; $t['caller'] = $p;
        $S['stack'][count($S['stack']) - 1]['to'] = 1 - $p;
        t_event($G, $p, 'say', ['text' => '¡Quiero ' . mb_strtolower(TRUCO_NAMES[$t['pendingLevel']]) . '!', 'shake' => true, 'slam' => $slam]);
    } else {
        t_need(t_can_call_truco($G, $p));
        $t['pendingLevel'] = $t['level'] + 1; $t['caller'] = $p;
        $S['stack'][] = ['type' => 'truco', 'to' => 1 - $p];
        t_event($G, $p, 'say', ['text' => '¡' . TRUCO_NAMES[$t['pendingLevel']] . '!', 'shake' => true, 'slam' => $slam]);
    }
}
function t_respond_truco(array &$G, int $p, bool $yes): void {
    t_need(t_live($G));
    $top = t_pending($G); t_need($top && $top['type'] === 'truco' && $top['to'] === $p);
    $S = &$G['S']; array_pop($S['stack']); $t = &$S['truco'];
    if ($yes) {
        $t['level'] = $t['pendingLevel']; $t['lastAccepter'] = $p; $t['pendingLevel'] = null;
        t_event($G, $p, 'say', ['text' => '¡Quiero!']);
    } else {
        $pts = $t['level']; $declined = $t['pendingLevel']; $t['pendingLevel'] = null; $caller = $t['caller'];
        t_event($G, $p, 'say', ['text' => 'No quiero']);
        t_end_hand($G, $caller, $pts, 'nq:' . $declined);
    }
}
function t_mazo(array &$G, int $p): void {
    t_need(t_live($G));
    $top = t_pending($G);
    if ($top) { t_need($top['to'] === $p && $top['type'] === 'truco'); t_respond_truco($G, $p, false); return; }
    t_need(t_turn($G) === $p);
    t_event($G, $p, 'say', ['text' => 'Me voy al mazo']);
    t_end_hand($G, 1 - $p, $G['S']['truco']['level'], 'mazo:' . $p);
}
/**
 * Abandono de la partida completa: el rival gana y se registra el resultado.
 * Se permite en cualquier momento mientras la partida no haya terminado.
 */
function t_abandon(array &$G, int $p): void {
    t_need(isset($G['S']) && !$G['over'], 'La partida ya terminó');
    $S = &$G['S'];
    $S['stack'] = [];
    $S['over'] = true;
    $S['summary'] = ['w' => 1 - $p, 'pts' => 0, 'why' => 'abandon:' . $p];
    $G['over'] = true;
    $G['winner'] = 1 - $p;
    t_event($G, $p, 'say', ['text' => 'Abandonó la partida']);
    t_event($G, $p, 'gameover', ['winner' => 1 - $p]);
}
/**
 * Gesto cosmético (apurar, golpe de mesa, etc.). El servidor no sabe qué se ve:
 * solo valida un id corto y lo retransmite como evento. Los clientes deciden el efecto.
 */
function t_emote(array &$G, int $p, string $id): void {
    t_need(t_live($G));
    $id = preg_replace('/[^a-z0-9-]/', '', strtolower($id));
    $id = $G['cosm'][$p]['emote'] ?? $id;
    t_need($id !== '' && strlen($id) <= 32, 'Gesto inválido');
    $now = time();
    t_need($now - (int)($G['S']['emoteAt'][$p] ?? 0) >= 2, 'Esperá un toque');
    $G['S']['emoteAt'][$p] = $now;
    t_event($G, $p, 'emote', ['id' => $id]);
}
function t_play_card(array &$G, int $p, int $idx): void {
    t_need(t_live($G) && !t_pending($G) && t_turn($G) === $p && isset($G['S']['hands'][$p][$idx]));
    $S = &$G['S'];
    $c = array_splice($S['hands'][$p], $idx, 1)[0];
    $S['played'][$p][] = $c;
    $b = count($S['results']);
    t_event($G, $p, 'play', ['b' => $b]);
    if (count($S['played'][0]) > $b && count($S['played'][1]) > $b) {
        $r0 = t_rank($S['played'][0][$b]); $r1 = t_rank($S['played'][1][$b]);
        $res = $r0 === $r1 ? 'p' : ($r0 > $r1 ? 0 : 1);
        $S['results'][] = $res;
        $S['leaders'][] = $res === 'p' ? $S['leaders'][$b] : $res;
        $w = t_hand_winner($S['results'], $G['mano']);
        if ($w !== null) t_end_hand($G, $w, $S['truco']['level'], 'bazas');
    }
}
/** Avanza a la próxima mano cuando los dos tocaron "Siguiente" o pasaron unos segundos. */
function t_maybe_next(array &$G, int $autoSeconds = 12): bool {
    if ($G['over'] || !isset($G['S']) || !$G['S']['over']) return false;
    $S = $G['S'];
    if (($S['ready'][0] && $S['ready'][1]) || ($S['overAt'] && time() - $S['overAt'] >= $autoSeconds)) {
        t_new_hand($G); return true;
    }
    return false;
}
function t_ready(array &$G, int $p): void {
    t_need(isset($G['S']) && $G['S']['over'] && !$G['over']);
    $G['S']['ready'][$p] = true;
    t_maybe_next($G);
}

/** Despacha una acción del cliente. */
function t_apply(array &$G, int $p, array $a): void {
    switch ($a['type'] ?? '') {
        case 'play': t_play_card($G, $p, (int)($a['idx'] ?? -1)); break;
        case 'envido': t_call_envido($G, $p, (string)($a['k'] ?? '')); break;
        case 'envidoResp': t_respond_envido($G, $p, !empty($a['yes'])); break;
        case 'truco': t_call_truco($G, $p); break;
        case 'trucoResp': t_respond_truco($G, $p, !empty($a['yes'])); break;
        case 'mazo': t_mazo($G, $p); break;
        case 'abandon': t_abandon($G, $p); break;
        case 'emote': t_emote($G, $p, (string)($a['id'] ?? '')); break;
        case 'next': t_ready($G, $p); break;
        default: throw new TrucoError('Acción desconocida');
    }
}

/** Vista para un jugador: rota los asientos para que el que mira sea siempre el 0 y oculta la mano rival. */
function t_view(array $G, int $me): array {
    $rot = fn($x) => ($x === null || $x === 'p') ? $x : (($x + $me) % 2); // abs -> rel (1-me swap)
    $pair = fn($a) => $me === 0 ? $a : [$a[1], $a[0]];
    $v = [
        'target' => $G['target'], 'scores' => $pair($G['scores']), 'mano' => $rot($G['mano']),
        'over' => $G['over'], 'winner' => $rot($G['winner']), 'handNo' => $G['handNo'], 'seq' => $G['seq'],
    ];
    $v['events'] = array_map(function ($e) use ($rot, $pair) {
        $e['p'] = $rot($e['p']);
        if (isset($e['winner'])) $e['winner'] = $rot($e['winner']);
        if (isset($e['w'])) $e['w'] = $rot($e['w']);
        if (isset($e['mano'])) $e['mano'] = $rot($e['mano']);
        if (isset($e['e'])) $e['e'] = $pair($e['e']);
        return $e;
    }, $G['events']);
    if (!isset($G['S'])) return $v;
    $S = $G['S'];
    $showOpp = $S['over'] || $G['over'];
    $opp = 1 - $me;
    $v['S'] = [
        'myHand' => $S['hands'][$me],
        'oppCount' => count($S['hands'][$opp]),
        'myOrig' => $S['orig'][$me],
        'oppOrig' => $showOpp ? $S['orig'][$opp] : null,
        'played' => $pair($S['played']),
        'results' => array_map($rot, $S['results']),
        'leaders' => array_map($rot, $S['leaders']),
        'envido' => [
            'calls' => $S['envido']['calls'], 'lastCaller' => $rot($S['envido']['lastCaller']), 'done' => $S['envido']['done'],
            'reveal' => $S['envido']['reveal'] ? (function ($r) use ($rot, $pair) {
                if (isset($r['e'])) $r['e'] = $pair($r['e']);
                $r['w'] = $rot($r['w']); return $r;
            })($S['envido']['reveal']) : null,
        ],
        'truco' => [
            'level' => $S['truco']['level'], 'pendingLevel' => $S['truco']['pendingLevel'],
            'caller' => $rot($S['truco']['caller']), 'lastAccepter' => $rot($S['truco']['lastAccepter']),
        ],
        'stack' => array_map(fn($x) => ['type' => $x['type'], 'to' => $rot($x['to'])], $S['stack']),
        'over' => $S['over'],
        'summary' => $S['summary'] ? ['w' => $rot($S['summary']['w']), 'pts' => $S['summary']['pts'], 'why' => t_why($S['summary']['why'], $rot)] : null,
        'ready' => $pair($S['ready']),
    ];
    return $v;
}
function t_why(string $why, callable $rot): array {
    if (str_starts_with($why, 'nq:')) return ['k' => 'nq', 'lvl' => (int)substr($why, 3)];
    if (str_starts_with($why, 'mazo:')) return ['k' => 'mazo', 'p' => $rot((int)substr($why, 5))];
    if (str_starts_with($why, 'abandon:')) return ['k' => 'abandon', 'p' => $rot((int)substr($why, 8))];
    return ['k' => $why];
}
