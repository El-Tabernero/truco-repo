<?php
// Tests del motor: casos fijos + miles de partidas al azar verificando invariantes.
require __DIR__ . '/../lib/truco.php';
$fails = 0;
function eq($a, $b, $m) { global $fails; if ($a !== $b) { $fails++; echo "FALLA $m: " . json_encode($a) . " != " . json_encode($b) . "\n"; } }
$c = fn($n, $s) => ['n' => $n, 's' => $s];
eq(t_rank($c(1,'espada')), 14, 'ancho espada'); eq(t_rank($c(1,'copa')), 8, 'ancho falso'); eq(t_rank($c(7,'copa')), 4, '7 falso');
eq(t_envido_points([$c(7,'oro'),$c(6,'oro'),$c(1,'espada')]), 33, '33');
eq(t_envido_points([$c(12,'oro'),$c(11,'oro'),$c(3,'copa')]), 20, 'figuras');
eq(t_env_next([]), ['E','R','F'], 'next0'); eq(t_env_next(['E','E']), ['R','F'], 'nextEE'); eq(t_env_next(['R']), ['F'], 'nextR');
eq(t_env_rejected(['E','E','R']), 4, 'rej EER'); eq(t_env_accepted(['F'], 15, [3,10]), 5, 'falta');
eq(t_hand_winner([0,1,'p'], 1), 0, 'parda 3ra'); eq(t_hand_winner(['p','p','p'], 1), 1, 'pardas mano'); eq(t_hand_winner(['p',1], 0), 1, 'parda 1ra');

function options(array $G, int $p): array {
    $o = []; if (!t_live($G)) return $o;
    $top = t_pending($G);
    if ($top && $top['to'] === $p) {
        if ($top['type'] === 'envido') {
            $o[] = ['type'=>'envidoResp','yes'=>true]; $o[] = ['type'=>'envidoResp','yes'=>false];
            foreach (t_env_next($G['S']['envido']['calls']) as $k) $o[] = ['type'=>'envido','k'=>$k];
        } else {
            $o[] = ['type'=>'trucoResp','yes'=>true]; $o[] = ['type'=>'trucoResp','yes'=>false];
            if ($G['S']['truco']['pendingLevel'] < 4) $o[] = ['type'=>'truco'];
            if (t_can_envido($G, $p)) foreach (['E','R','F'] as $k) $o[] = ['type'=>'envido','k'=>$k];
        }
    } elseif (!$top && t_turn($G) === $p) {
        foreach ($G['S']['hands'][$p] as $i => $_) { $o[] = ['type'=>'play','idx'=>$i]; $o[] = ['type'=>'play','idx'=>$i]; $o[] = ['type'=>'play','idx'=>$i]; }
        if (t_can_envido($G, $p)) foreach (['E','R','F'] as $k) $o[] = ['type'=>'envido','k'=>$k];
        if (t_can_call_truco($G, $p)) $o[] = ['type'=>'truco'];
        if (mt_rand(1, 30) === 1) $o[] = ['type'=>'mazo'];
    }
    return $o;
}
$games = 3000; $hands = 0; $illegalOk = 0;
for ($g = 0; $g < $games; $g++) {
    $G = t_new_game($g % 2 ? 30 : 15); t_new_hand($G);
    for ($step = 0; $step < 5000 && !$G['over']; $step++) {
        if ($G['S']['over']) { t_ready($G, 0); t_ready($G, 1); $hands++; continue; }
        $p = t_turn($G); $o = options($G, $p);
        if (!$o) { echo "FALLA: sin opciones para $p\n"; $fails++; break; }
        $before = $G['scores'];
        t_apply($G, $p, $o[array_rand($o)]);
        // invariantes
        $S = $G['S'];
        if (count($S['hands'][0]) + count($S['played'][0]) !== 3 || count($S['hands'][1]) + count($S['played'][1]) !== 3) { echo "FALLA cartas\n"; $fails++; break 2; }
        if ($G['scores'][0] < $before[0] || $G['scores'][1] < $before[1]) { echo "FALLA puntaje baja\n"; $fails++; break 2; }
        // el rival no puede actuar fuera de turno
        try { t_apply($G, 1 - t_turn($G), ['type'=>'play','idx'=>0]); if (t_live($G)) { echo "FALLA jugó fuera de turno\n"; $fails++; } } catch (TrucoError $e) { $illegalOk++; }
    }
    if (!$G['over']) { echo "FALLA partida sin terminar\n"; $fails++; }
    if (max($G['scores']) !== $G['target'] || $G['scores'][$G['winner']] !== $G['target']) { echo "FALLA ganador\n"; $fails++; }
}
// gesto cosmético: se retransmite como evento y tiene límite de frecuencia
$G = t_new_game(15); t_new_hand($G);
t_apply($G, 0, ['type' => 'emote', 'id' => 'nudge']);
$last = end($G['events']);
eq($last['type'], 'emote', 'emote tipo'); eq($last['id'], 'nudge', 'emote id');
$blocked = false;
try { t_apply($G, 0, ['type' => 'emote', 'id' => 'nudge']); } catch (TrucoError $e) { $blocked = true; }
eq($blocked, true, 'emote rate limit');
// abandono de partida completa
$G = t_new_game(15); t_new_hand($G);
t_apply($G, 0, ['type' => 'abandon']);
eq($G['over'], true, 'abandon over'); eq($G['winner'], 1, 'abandon winner'); eq($G['S']['summary']['why'], 'abandon:0', 'abandon why');
$blocked = false;
try { t_apply($G, 1, ['type' => 'abandon']); } catch (TrucoError $e) { $blocked = true; }
eq($blocked, true, 'abandon despues de terminar');
// vista: no filtra la mano rival
$G = t_new_game(15); t_new_hand($G);
$v = t_view($G, 1);
eq($v['S']['myHand'], $G['S']['hands'][1], 'vista mano propia');
eq($v['S']['oppOrig'], null, 'vista oculta rival');
eq(strpos(json_encode($v), json_encode($G['S']['hands'][0][0])) === false || in_array($G['S']['hands'][0][0], $G['S']['hands'][1]), true, 'no filtra cartas');
echo "partidas: $games, manos: $hands, jugadas ilegales rechazadas: $illegalOk, fallas: $fails\n";
exit($fails ? 1 : 0);
