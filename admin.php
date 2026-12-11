<?php
/**
 * Panel de administración de mazos (skins).
 * Primera vez: pide el código de data/setup-code.txt (solo visible desde el administrador de archivos del hosting)
 * y una contraseña nueva. Después, entrar con esa contraseña.
 */
declare(strict_types=1);
require __DIR__ . '/lib/skins.php';
t_ensure_dirs();

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_name('truco_admin');
session_start();
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

const AUTH_FILE = T_DATA . '/admin.json';
const SETUP_FILE = T_DATA . '/setup-code.txt';
const SUITS_ES = ['espada' => 'Espada', 'basto' => 'Basto', 'oro' => 'Oro', 'copa' => 'Copa'];
const NUMS_ES = [1, 2, 3, 4, 5, 6, 7, 10, 11, 12];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function auth(): ?array { return is_file(AUTH_FILE) ? json_decode((string)file_get_contents(AUTH_FILE), true) : null; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function check_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Sesión vencida, recargá la página.'); } }
function flash(string $m): void { $_SESSION['flash'][] = $m; }
function back_to(string $q = ''): void { header('Location: admin.php?v=mazos' . $q); exit; }
function ajax_out(array $d): void { header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
$AJAX = !empty($_POST['ajax']);
function files_array(array $f): array {
    if (!is_array($f['name'])) return [$f];
    $out = [];
    foreach ($f['name'] as $i => $n) $out[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    return $out;
}
function slug(string $s): string {
    $s = mb_strtolower(strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']));
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return ($s ?: 'mazo') . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
}
/** Sube dorso y caras a un mazo. Devuelve [guardadas, errores]. */
function upload_into(array &$skin): array {
    $dir = T_SKINS . '/' . $skin['id']; $ok = 0; $errs = [];
    if (!empty($_FILES['back']) && ($_FILES['back']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
        $r = save_card_image($_FILES['back'], $dir, 'dorso');
        if (str_ends_with($r, '.webp') || str_ends_with($r, '.png')) {
            if (!empty($skin['back'])) @unlink($dir . '/' . $skin['back']);
            $skin['back'] = $r; $ok++;
            // Miniatura para el selector del juego (90x135): el dorso completo no se descarga al inicio.
            $t = make_thumb($dir . '/' . $r, $dir . '/thumb-' . pathinfo($r, PATHINFO_FILENAME));
            if ($t) {
                if (!empty($skin['thumb'])) @unlink($dir . '/' . $skin['thumb']);
                $skin['thumb'] = basename($t);
            }
        } else $errs[] = 'Dorso: ' . $r;
    }
    if (!empty($_FILES['faces'])) {
        foreach (files_array($_FILES['faces']) as $f) {
            if ($f['error'] === UPLOAD_ERR_NO_FILE) continue;
            $key = card_key_from_name($f['name']);
            if (!$key) { $errs[] = h($f['name']) . ': no entiendo qué carta es (nombrala tipo "1-espada.png")'; continue; }
            $r = save_card_image($f, $dir, $key);
            if (str_ends_with($r, '.webp') || str_ends_with($r, '.png')) {
                if (!empty($skin['faces'][$key])) @unlink($dir . '/' . $skin['faces'][$key]);
                $skin['faces'][$key] = $r; $ok++;
            } else $errs[] = h($f['name']) . ': ' . $r;
        }
    }
    return [$ok, $errs];
}

$A = auth();
$action = $_POST['do'] ?? '';

/* ---------- configuración inicial ---------- */
if (!$A) {
    if (!is_file(SETUP_FILE)) file_put_contents(SETUP_FILE, (string)random_int(10000000, 99999999) . "\n", LOCK_EX);
    $err = '';
    if ($action === 'setup') {
        check_csrf();
        // tolera espacios, minúsculas y la confusión entre O/0 e I/1
        $norm = fn($x) => strtr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$x)), ['O' => '0', 'I' => '1', 'L' => '1']);
        $code = $norm($_POST['code'] ?? '');
        $p1 = (string)($_POST['pass'] ?? ''); $p2 = (string)($_POST['pass2'] ?? '');
        if (!hash_equals($norm(file_get_contents(SETUP_FILE)), $code)) { sleep(1); $err = 'El código no coincide. Revisá que sea el de data/setup-code.txt (el 0 es un cero).'; }
        elseif (mb_strlen($p1) < 10) $err = 'La contraseña tiene que tener al menos 10 caracteres.';
        elseif ($p1 !== $p2) $err = 'Las contraseñas no coinciden.';
        else {
            file_put_contents(AUTH_FILE, json_encode(['hash' => password_hash($p1, PASSWORD_DEFAULT)]), LOCK_EX);
            @unlink(SETUP_FILE);
            session_regenerate_id(true); $_SESSION['ok'] = true;
            flash('Listo, ya podés subir tus mazos.'); header('Location: admin.php'); exit;
        }
    }
    page('Configurar el panel', function () use ($err) { ?>
      <h1>Configurar el panel</h1>
      <p>Para crear tu contraseña necesitás el código de seguridad. Está en el administrador de archivos de tu hosting, en <code>truco-online/data/setup-code.txt</code>.</p>
      <?php if ($err) echo '<p class="err">' . h($err) . '</p>'; ?>
      <form method="post" class="stack">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="setup">
        <label>Código de seguridad<input name="code" required autocomplete="off"></label>
        <label>Contraseña nueva (mínimo 10 caracteres)<input name="pass" type="password" required minlength="10" autocomplete="new-password"></label>
        <label>Repetila<input name="pass2" type="password" required minlength="10" autocomplete="new-password"></label>
        <button class="primary">Crear contraseña</button>
      </form>
    <?php });
    exit;
}

/* ---------- login ---------- */
if ($action === 'logout') { check_csrf(); session_destroy(); header('Location: admin.php'); exit; }
if (empty($_SESSION['ok'])) {
    $err = '';
    if ($action === 'login') {
        check_csrf();
        if (password_verify((string)($_POST['pass'] ?? ''), $A['hash'])) { session_regenerate_id(true); $_SESSION['ok'] = true; header('Location: admin.php'); exit; }
        sleep(2); $err = 'Contraseña incorrecta.';
    }
    page('Entrar', function () use ($err) { ?>
      <h1>Panel de mazos</h1>
      <?php if ($err) echo '<p class="err">' . h($err) . '</p>'; ?>
      <form method="post" class="stack">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="login">
        <label>Contraseña<input name="pass" type="password" required autocomplete="current-password" autofocus></label>
        <button class="primary">Entrar</button>
      </form>
    <?php });
    exit;
}

/* ---------- acciones ---------- */
if ($action) {
    check_csrf();
    $list = skins_load();
    $id = (string)($_POST['id'] ?? '');
    $i = $id !== '' ? skins_find($list, $id) : null;
    if ($action === 'create') {
        $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 30)) ?: 'Mazo nuevo';
        $skin = ['id' => slug($name), 'name' => $name, 'back' => null, 'thumb' => null, 'faces' => [], 'active' => empty($_POST['hidden']), 'created' => time()];
        [$ok, $errs] = upload_into($skin);
        if (empty($skin['back'])) { rrmdir(T_SKINS . '/' . $skin['id']); $errs[] = 'El mazo necesita al menos el dorso.'; if ($AJAX) ajax_out(['error' => implode(' ', $errs)]); foreach ($errs as $e) flash($e); back_to(); }
        $list[] = $skin; skins_save($list);
        if ($AJAX) ajax_out(['id' => $skin['id'], 'ok' => $ok, 'errs' => $errs]);
        flash("Mazo «" . h($name) . "» creado con $ok imagen(es)."); foreach ($errs as $e) flash($e);
        back_to('#' . $skin['id']);
    }
    if ($i === null) { flash('Ese mazo no existe.'); back_to(); }
    if ($action === 'upload') {
        [$ok, $errs] = upload_into($list[$i]); skins_save($list);
        if ($AJAX) ajax_out(['id' => $id, 'ok' => $ok, 'errs' => $errs]);
        flash("Se guardaron $ok imagen(es)."); foreach ($errs as $e) flash($e);
    } elseif ($action === 'toggle') {
        $list[$i]['active'] = empty($list[$i]['active']); skins_save($list);
        flash($list[$i]['active'] ? 'Mazo visible en el juego.' : 'Mazo oculto del juego.');
    } elseif ($action === 'rename') {
        $list[$i]['name'] = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 30)) ?: $list[$i]['name']; skins_save($list); flash('Nombre actualizado.');
    } elseif ($action === 'delface') {
        $k = (string)($_POST['key'] ?? '');
        if (isset($list[$i]['faces'][$k])) { @unlink(T_SKINS . '/' . $id . '/' . $list[$i]['faces'][$k]); unset($list[$i]['faces'][$k]); skins_save($list); flash('Cara borrada: vuelve a la del mazo común.'); }
    } elseif ($action === 'delete') {
        rrmdir(T_SKINS . '/' . $id); array_splice($list, $i, 1); skins_save($list); flash('Mazo borrado.'); back_to();
    }
    back_to('#' . $id);
}

/* ---------- panel ---------- */
$view = $_GET['v'] ?? 'resumen';
if ($view !== 'mazos') {
    require __DIR__ . '/lib/db.php';
    $D = dashboard_data();
    if ($view === 'json') { header('Content-Type: application/json'); echo json_encode($D['now'], JSON_UNESCAPED_UNICODE); exit; }
    page('Resumen', function () use ($D) { nav('resumen'); render_dashboard($D); });
    exit;
}
$list = skins_load();
page('Mazos', function () use ($list) { nav('mazos'); ?>
  <?php foreach ($_SESSION['flash'] ?? [] as $m) echo '<p class="flash">' . $m . '</p>'; unset($_SESSION['flash']); ?>

  <section class="card-box">
    <h2>Crear un mazo</h2>
    <p class="muted">El <b>dorso</b> es obligatorio. Las <b>caras</b> son opcionales: las que no subas se ven con el diseño común. Nombrá cada cara con el número y el palo, por ejemplo <code>1-espada.png</code>, <code>7-oro.jpg</code> o <code>12 de copas.png</code>, y podés seleccionar las 40 juntas. Las imágenes se recortan a formato carta (2:3).</p>
    <form method="post" enctype="multipart/form-data" class="stack">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="create">
      <label>Nombre del mazo<input name="name" maxlength="30" required placeholder="Ej: Filete Dorado"></label>
      <label>Dorso (tapa)<input type="file" name="back" accept="image/png,image/jpeg,image/webp,image/gif" required></label>
      <label>Caras (opcional, podés elegir varias)<input type="file" name="faces[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple></label>
      <label class="check"><input type="checkbox" name="hidden" value="1"> Crear oculto: solo vos lo ves en el juego (vista previa)</label>
      <button class="primary">Crear mazo</button>
    </form>
  </section>

  <?php if (!$list) echo '<p class="muted">Todavía no subiste ningún mazo.</p>'; ?>
  <?php foreach ($list as $s): $base = 'uploads/skins/' . h($s['id']) . '/'; $n = count($s['faces'] ?? []); ?>
  <section class="card-box" id="<?= h($s['id']) ?>">
    <div class="skinhead">
      <?php if ($s['back']) echo '<img class="backprev" src="' . $base . h($s['back']) . '" alt="Dorso">'; ?>
      <div>
        <h2><?= h($s['name']) ?> <span class="pill <?= !empty($s['active']) ? 'on' : 'off' ?>"><?= !empty($s['active']) ? 'Visible' : 'Oculto · solo vos lo ves' ?></span></h2>
        <p class="muted"><?= $n ?> de 40 caras personalizadas</p>
        <div class="row">
          <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= h($s['id']) ?>"><button class="ghost"><?= !empty($s['active']) ? 'Ocultar del juego' : 'Mostrar en el juego' ?></button></form>
          <form method="post" onsubmit="return confirm('¿Borrar el mazo «<?= h($s['name']) ?>» y todas sus imágenes?')"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= h($s['id']) ?>"><button class="danger">Borrar mazo</button></form>
        </div>
      </div>
    </div>
    <details><summary>Cambiar nombre, dorso o subir caras</summary>
      <form method="post" class="row"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="rename"><input type="hidden" name="id" value="<?= h($s['id']) ?>"><input name="name" value="<?= h($s['name']) ?>" maxlength="30"><button class="ghost">Guardar nombre</button></form>
      <form method="post" enctype="multipart/form-data" class="stack"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="upload"><input type="hidden" name="id" value="<?= h($s['id']) ?>">
        <label>Nuevo dorso<input type="file" name="back" accept="image/*"></label>
        <label>Caras nuevas o de reemplazo<input type="file" name="faces[]" accept="image/*" multiple></label>
        <button class="primary">Subir</button></form>
    </details>
    <div class="grid">
      <?php foreach (SUITS_ES as $suit => $label) foreach (NUMS_ES as $num): $k = "$num-$suit"; $has = !empty($s['faces'][$k]); ?>
        <div class="slot <?= $has ? 'has' : '' ?>">
          <?php if ($has): ?><img src="<?= $base . h($s['faces'][$k]) ?>" alt="<?= h("$num de $label") ?>" loading="lazy">
            <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="delface"><input type="hidden" name="id" value="<?= h($s['id']) ?>"><input type="hidden" name="key" value="<?= h($k) ?>"><button class="x" title="Borrar esta cara">×</button></form>
          <?php else: ?><span><?= $num ?><br><small><?= $label ?></small></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
<?php });


function nav(string $active): void { ?>
  <div class="top"><h1>Truco · Admin</h1>
    <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="logout"><button class="ghost">Salir</button></form></div>
  <nav class="tabs"><a href="admin.php" class="<?= $active === 'resumen' ? 'on' : '' ?>">Resumen</a><a href="admin.php?v=mazos" class="<?= $active === 'mazos' ? 'on' : '' ?>">Mazos</a></nav>
<?php }

/** Números del panel: salas en vivo (tabla de salas) + contadores diarios (truco_stats). */
function dashboard_data(): array {
    $tz = new DateTimeZone('America/Argentina/Buenos_Aires');
    $now = time();
    $rooms = db()->query('SELECT code, state, name0, name1, tok1, seen0, seen1, updated, created FROM truco_rooms WHERE updated > ' . ($now - 7 * 86400) . ' ORDER BY updated DESC LIMIT 400')->fetchAll();
    $playing = 0; $waiting = 0; $online = 0; $recent = [];
    foreach ($rooms as $r) {
        $G = json_decode($r['state'], true);
        $live = $now - (int)$r['updated'] < 90 || max((int)$r['seen0'], (int)$r['seen1']) > $now - 30;
        $status = !$r['tok1'] ? ($now - (int)$r['updated'] < 600 ? 'Esperando rival' : 'Sin rival') : (!empty($G['over']) ? 'Terminada' : ($live ? 'Jugando' : 'Abandonada'));
        if ($status === 'Jugando') $playing++;
        if ($status === 'Esperando rival') $waiting++;
        if ((int)$r['seen0'] > $now - 30) $online++;
        if ($r['tok1'] && (int)$r['seen1'] > $now - 30) $online++;
        if (count($recent) < 15) $recent[] = [
            'code' => $r['code'], 'p0' => $r['name0'], 'p1' => $r['name1'] ?: '—', 'status' => $status,
            'score' => isset($G['S']) || !empty($G['over']) ? $G['scores'][0] . ' a ' . $G['scores'][1] : '—', 'target' => $G['target'] ?? 15,
            'ago' => $now - (int)$r['updated'],
        ];
    }
    $days = []; for ($i = 13; $i >= 0; $i--) $days[] = (new DateTime("-$i days", $tz))->format('Y-m-d');
    $st = db()->prepare('SELECT day, metric, n FROM truco_stats WHERE day >= ?'); $st->execute([(new DateTime('-29 days', $tz))->format('Y-m-d')]);
    $m = []; $skins = [];
    foreach ($st->fetchAll() as $x) {
        $m[$x['metric']][$x['day']] = (int)$x['n'];
        if (str_starts_with($x['metric'], 'skin:')) $skins[substr($x['metric'], 5)] = ($skins[substr($x['metric'], 5)] ?? 0) + (int)$x['n'];
    }
    $series = fn($k) => array_map(fn($d) => $m[$k][$d] ?? 0, $days);
    $today = end($days);
    $tot = fn($k) => array_sum($m[$k] ?? []);
    arsort($skins);
    $names = ['clasico' => 'Clásico', 'pampa' => 'Pampa', 'noche' => 'Noche'];
    foreach (skins_load() as $k) $names[$k['id']] = $k['name'];
    $skinRows = []; foreach ($skins as $id => $n) $skinRows[] = ['name' => $names[$id] ?? $id, 'n' => $n];
    return [
        'now' => ['playing' => $playing, 'waiting' => $waiting, 'online' => $online],
        'today' => ['visit' => $m['visit'][$today] ?? 0, 'online' => $m['room_joined'][$today] ?? 0, 'bot' => $m['bot_start'][$today] ?? 0, 'install' => $m['install'][$today] ?? 0],
        'month' => ['visit' => $tot('visit'), 'online' => $tot('room_joined'), 'online_end' => $tot('online_end'), 'bot' => $tot('bot_start'), 'bot_end' => $tot('bot_end'), 'install' => $tot('install'), 'voice' => $tot('voice_on')],
        'days' => $days, 'visits' => $series('visit'), 'onlineDaily' => $series('room_joined'), 'botDaily' => $series('bot_start'),
        'recent' => $recent, 'skins' => array_slice($skinRows, 0, 8),
    ];
}

function ago(int $s): string {
    if ($s < 60) return 'recién'; if ($s < 3600) return 'hace ' . intdiv($s, 60) . ' min';
    if ($s < 86400) return 'hace ' . intdiv($s, 3600) . ' h'; return 'hace ' . intdiv($s, 86400) . ' d';
}

function render_dashboard(array $D): void { $n = $D['now']; $t = $D['today']; $mo = $D['month']; ?>
  <?php foreach ($_SESSION['flash'] ?? [] as $f) echo '<p class="flash">' . $f . '</p>'; unset($_SESSION['flash']); ?>
  <section class="tiles">
    <div class="tile live"><span class="k">Jugando ahora</span><b id="kPlaying"><?= $n['playing'] ?></b><span class="s">partidas online</span></div>
    <div class="tile live"><span class="k">Conectados</span><b id="kOnline"><?= $n['online'] ?></b><span class="s"><span id="kWaiting"><?= $n['waiting'] ?></span> sala(s) esperando rival</span></div>
    <div class="tile"><span class="k">Visitas hoy</span><b><?= $t['visit'] ?></b><span class="s"><?= $mo['visit'] ?> en 30 días</span></div>
    <div class="tile"><span class="k">Partidas hoy</span><b><?= $t['online'] + $t['bot'] ?></b><span class="s"><?= $t['online'] ?> online · <?= $t['bot'] ?> contra el bot</span></div>
  </section>

  <section class="card-box">
    <h2>Partidas por día</h2><p class="muted">Últimos 14 días. Online = salas donde entraron los dos jugadores.</p>
    <div class="legend"><span><i style="background:var(--s1)"></i>Online</span><span><i style="background:var(--s2)"></i>Contra el bot</span></div>
    <div class="chart" id="chGames"></div>
    <details><summary>Ver como tabla</summary><table class="tbl"><tr><th>Día</th><th>Online</th><th>Contra el bot</th><th>Visitas</th></tr>
      <?php foreach ($D['days'] as $i => $d): ?><tr><td><?= h(date('d/m', strtotime($d))) ?></td><td><?= $D['onlineDaily'][$i] ?></td><td><?= $D['botDaily'][$i] ?></td><td><?= $D['visits'][$i] ?></td></tr><?php endforeach; ?>
    </table></details>
  </section>

  <section class="card-box">
    <h2>Visitas por día</h2><p class="muted">Personas que abrieron el juego (una vez por sesión del navegador).</p>
    <div class="chart" id="chVisits"></div>
  </section>

  <div class="cols">
    <section class="card-box">
      <h2>Últimos 30 días</h2>
      <table class="tbl kv">
        <tr><td>Partidas online empezadas</td><td><?= $mo['online'] ?></td></tr>
        <tr><td>Partidas online terminadas</td><td><?= $mo['online_end'] ?></td></tr>
        <tr><td>Partidas contra el bot</td><td><?= $mo['bot'] ?></td></tr>
        <tr><td>Contra el bot jugadas hasta el final</td><td><?= $mo['bot_end'] ?></td></tr>
        <tr><td>Instalaciones de la app</td><td><?= $mo['install'] ?></td></tr>
        <tr><td>Veces que activaron cantar por voz</td><td><?= $mo['voice'] ?></td></tr>
      </table>
    </section>
    <section class="card-box">
      <h2>Mazos más elegidos</h2><p class="muted">Al empezar una partida, últimos 30 días.</p>
      <?php if (!$D['skins']) echo '<p class="muted">Todavía no hay datos.</p>'; $max = max(1, ...array_column($D['skins'] ?: [['n' => 1]], 'n')); ?>
      <?php foreach ($D['skins'] as $k): ?>
        <div class="hbar"><span class="lbl"><?= h($k['name']) ?></span><span class="track"><span class="fill" style="width:<?= round($k['n'] / $max * 100) ?>%"></span></span><span class="val"><?= $k['n'] ?></span></div>
      <?php endforeach; ?>
    </section>
  </div>

  <section class="card-box">
    <h2>Salas recientes</h2>
    <?php if (!$D['recent']) echo '<p class="muted">Todavía no se creó ninguna sala online.</p>'; else { ?>
    <div class="scroll"><table class="tbl"><tr><th>Sala</th><th>Jugadores</th><th>Puntaje</th><th>Estado</th><th>Última actividad</th></tr>
      <?php foreach ($D['recent'] as $r): ?><tr><td><code><?= h($r['code']) ?></code></td><td><?= h($r['p0']) ?> vs <?= h($r['p1']) ?></td><td><?= h($r['score']) ?> <small class="muted">(a <?= (int)$r['target'] ?>)</small></td>
        <td><span class="st st-<?= h(strtolower(strtok($r['status'], ' '))) ?>"><?= h($r['status']) ?></span></td><td><?= ago($r['ago']) ?></td></tr><?php endforeach; ?>
    </table></div><?php } ?>
  </section>
  <p class="muted small">Se actualiza solo cada 20 segundos. Los conteos son anónimos: no se guardan IPs ni datos personales.</p>

  <div class="tip" id="tip" hidden></div>
  <script>
  const D = <?= json_encode(['days' => array_map(fn($d) => date('d/m', strtotime($d)), $D['days']), 'online' => $D['onlineDaily'], 'bot' => $D['botDaily'], 'visits' => $D['visits']]) ?>;
  const tip = document.getElementById('tip');
  // escala con pasos enteros: 4 líneas de grilla de 1, 2, 5, 10, 20, 50…
  function niceMax(v){ const raw = Math.max(1, v / 4), p = Math.pow(10, Math.floor(Math.log10(raw))); const step = [1,2,5,10].map(m => m*p).find(x => x >= raw); return step * 4; }
  // barras agrupadas o simples, 2px de separación, extremos redondeados, eje y recesivo
  function bars(el, series, colors, labels){
    const W = el.clientWidth || 600, H = 220, L = 34, B = 26, T = 10, R = 8;
    const n = D.days.length, k = series.length, max = niceMax(Math.max(1, ...series.flat()));
    const gw = (W - L - R) / n, bw = Math.max(3, Math.min(18, (gw - 8) / k - 2));
    const y = v => T + (H - T - B) * (1 - v / max);
    let s = `<svg viewBox="0 0 ${W} ${H}" width="100%" height="${H}" role="img">`;
    for (let i = 0; i <= 4; i++) { const v = max * i / 4, yy = y(v); s += `<line x1="${L}" x2="${W-R}" y1="${yy}" y2="${yy}" class="grid"/><text x="${L-6}" y="${yy+4}" class="ax" text-anchor="end">${+v.toFixed(1)}</text>`; }
    D.days.forEach((d, i) => {
      const gx = L + gw * i + (gw - (bw * k + 2 * (k - 1))) / 2;
      series.forEach((ser, j) => { const v = ser[i], x = gx + j * (bw + 2), yy = y(v), h = (H - B) - yy;
        if (v > 0) s += `<path d="M${x},${H-B} V${yy+Math.min(4,h)} q0,-${Math.min(4,h)} ${Math.min(4,bw/2)},-${Math.min(4,h)} H${x+bw-Math.min(4,bw/2)} q${Math.min(4,bw/2)},0 ${Math.min(4,bw/2)},${Math.min(4,h)} V${H-B} Z" fill="${colors[j]}"/>`; });
      if (i % 2 === (n - 1) % 2) s += `<text x="${L + gw*i + gw/2}" y="${H-8}" class="ax" text-anchor="middle">${d}</text>`;
      s += `<rect x="${L + gw*i}" y="${T}" width="${gw}" height="${H-T-B}" fill="transparent" data-i="${i}" class="hit"/>`;
    });
    el.innerHTML = s + `<line x1="${L}" x2="${W-R}" y1="${H-B}" y2="${H-B}" class="base"/></svg>`;
    el.querySelectorAll('.hit').forEach(r => {
      r.addEventListener('mousemove', e => { const i = +r.dataset.i;
        tip.innerHTML = `<b>${D.days[i]}</b>` + series.map((ser, j) => `<div><i style="background:${colors[j]}"></i>${labels[j]}: <b>${ser[i]}</b></div>`).join('');
        tip.hidden = false; tip.style.left = Math.min(e.clientX + 12, innerWidth - 170) + 'px'; tip.style.top = (e.clientY + 12) + 'px'; r.classList.add('on'); });
      r.addEventListener('mouseleave', () => { tip.hidden = true; r.classList.remove('on'); });
    });
  }
  const cs = getComputedStyle(document.documentElement);
  const C1 = cs.getPropertyValue('--s1').trim(), C2 = cs.getPropertyValue('--s2').trim();
  function draw(){ bars(document.getElementById('chGames'), [D.online, D.bot], [C1, C2], ['Online', 'Contra el bot']);
                   bars(document.getElementById('chVisits'), [D.visits], [C1], ['Visitas']); }
  draw(); addEventListener('resize', draw);
  // en vivo: actualiza los contadores sin recargar
  setInterval(async () => { if (document.hidden) return;
    try { const j = await (await fetch('admin.php?v=json', {credentials: 'same-origin'})).json();
      kPlaying.textContent = j.playing; kOnline.textContent = j.online; kWaiting.textContent = j.waiting; } catch (_) {} }, 20000);
  </script>
<?php }

function page(string $title, callable $body): void { ?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($title) ?> · Truco</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#123d25;color:#1b1b1b;padding:16px}
main{max-width:860px;margin:0 auto}h1{color:#fbf6ea;margin:8px 0 14px;font-size:26px}h2{margin:0 0 6px;font-size:19px;color:#1f5d3a}
.card-box{background:#fbf6ea;border:3px solid #e3b75a;border-radius:16px;padding:16px;margin:0 0 16px}
.stack{display:flex;flex-direction:column;gap:10px}label{display:flex;flex-direction:column;gap:4px;font-weight:700;font-size:14px}
input{font:inherit;padding:9px 10px;border:2px solid #d8c9a3;border-radius:10px;background:#fff}input[type=file]{padding:7px}
button{font:inherit;font-weight:800;border-radius:10px;padding:9px 14px;cursor:pointer;border:2px solid transparent}
.primary{background:#1f5d3a;color:#fff}.ghost{background:#fff;border-color:#1f5d3a;color:#1f5d3a}.danger{background:#fff;border-color:#b23a3a;color:#b23a3a}
.row{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0}.muted{color:#5b4d36;font-size:14px}
.err{background:#fde8e8;color:#8a1f1f;padding:8px 12px;border-radius:10px}.flash{background:#e5f2ea;color:#1f5d3a;padding:8px 12px;border-radius:10px;margin:0 0 8px}
.top{display:flex;justify-content:space-between;align-items:center}.top h1{margin:0}
.skinhead{display:flex;gap:14px;align-items:flex-start}.backprev{width:84px;aspect-ratio:2/3;object-fit:cover;border-radius:8px;border:2px solid #e3b75a}
.pill{font-size:11px;border-radius:999px;padding:2px 8px;vertical-align:3px}.pill.on{background:#e5f2ea;color:#1f5d3a}.pill.off{background:#eee;color:#666}
details{margin:8px 0}summary{cursor:pointer;font-weight:800;color:#1f5d3a;padding:4px 0}
.grid{display:grid;grid-template-columns:repeat(10,1fr);gap:6px;margin-top:10px}
.slot{aspect-ratio:2/3;border:2px dashed #d8c9a3;border-radius:6px;position:relative;display:flex;align-items:center;justify-content:center;text-align:center;font-size:12px;font-weight:800;color:#8a7a5a;overflow:hidden}
.slot.has{border-style:solid;border-color:#1f5d3a}.slot img{width:100%;height:100%;object-fit:cover}
.slot form{position:absolute;top:2px;right:2px}.x{padding:0 6px;font-size:14px;line-height:18px;background:rgba(255,255,255,.9);border-color:#b23a3a;color:#b23a3a}
label.check{flex-direction:row;align-items:center;gap:8px;font-weight:600}label.check input{width:18px;height:18px}
code{background:#efe6cf;padding:1px 5px;border-radius:5px}
@media (max-width:640px){.grid{grid-template-columns:repeat(5,1fr)}}
.progress{font-weight:800;color:#1f5d3a}
:root{--s1:#257de0;--s2:#f47230}
.tabs{display:flex;gap:6px;margin:10px 0 14px}.tabs a{color:#fbf6ea;text-decoration:none;font-weight:800;padding:8px 14px;border-radius:999px;border:2px solid rgba(255,255,255,.25)}.tabs a.on{background:#fbf6ea;color:#1f5d3a;border-color:#fbf6ea}
.tiles{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px}
.tile{background:#fbf6ea;border:3px solid #e3b75a;border-radius:14px;padding:12px 14px;display:flex;flex-direction:column;gap:2px}
.tile .k{font-size:13px;font-weight:800;color:#5b4d36}.tile b{font-size:34px;color:#1f5d3a;line-height:1.1}.tile .s{font-size:12px;color:#5b4d36}
.tile.live .k::before{content:"";display:inline-block;width:8px;height:8px;border-radius:50%;background:#2f9e55;margin-right:6px;vertical-align:1px;box-shadow:0 0 0 3px rgba(47,158,85,.25)}
.legend{display:flex;gap:14px;font-size:13px;font-weight:700;margin:4px 0}.legend i,.tip i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:6px;vertical-align:-1px}
.chart svg .grid{stroke:#e6dcc4;stroke-width:1}.chart svg .base{stroke:#bfb08a;stroke-width:1}.chart svg .ax{font-size:11px;fill:#6b5d45}.chart svg .hit.on{fill:rgba(31,93,58,.06)}
.tip{position:fixed;z-index:9;background:#1b1b1b;color:#fff;font-size:12px;padding:8px 10px;border-radius:8px;pointer-events:none;min-width:140px}
.tbl{width:100%;border-collapse:collapse;font-size:14px}.tbl th{text-align:left;font-size:12px;color:#5b4d36;border-bottom:2px solid #e6dcc4;padding:6px}.tbl td{border-bottom:1px solid #eee3c8;padding:7px 6px}
.tbl.kv td:last-child{text-align:right;font-weight:800;color:#1f5d3a}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:16px}.cols .card-box{margin:0 0 16px}
.hbar{display:grid;grid-template-columns:110px 1fr 40px;align-items:center;gap:8px;margin:6px 0;font-size:14px}.hbar .track{height:12px;background:#efe6cf;border-radius:6px;overflow:hidden}.hbar .fill{display:block;height:100%;background:var(--s1);border-radius:0 6px 6px 0}.hbar .val{text-align:right;font-weight:800}
.st{font-size:12px;font-weight:800;padding:2px 8px;border-radius:999px;background:#eee;color:#555}.st-jugando{background:#e5f2ea;color:#1f5d3a}.st-esperando{background:#fff3d6;color:#8a5a00}.st-terminada{background:#e8eef8;color:#2b5fa8}
.scroll{overflow-x:auto}.small{font-size:12px;color:#cfe3d6!important}
@media (max-width:760px){.tiles{grid-template-columns:repeat(2,1fr)}.cols{grid-template-columns:1fr}}

</style></head><body><main><?php $body(); ?></main>
<script>
// Sube las caras de a tandas: el servidor acepta pocos archivos por envío.
const BATCH = <?= max(1, min(15, (int)ini_get('max_file_uploads') - 2)) ?>;
document.querySelectorAll('form[enctype]').forEach(form => form.addEventListener('submit', async e => {
  const faces = form.querySelector('input[name="faces[]"]'), back = form.querySelector('input[name="back"]');
  const files = faces ? [...faces.files] : [];
  if (files.length <= BATCH) return;               // pocas: envío normal
  e.preventDefault();
  const btn = form.querySelector('button.primary'); btn.disabled = true;
  const msg = document.createElement('p'); msg.className = 'progress'; form.appendChild(msg);
  const base = new FormData(form); base.delete('faces[]'); base.delete('back'); base.append('ajax', '1');
  let id = base.get('id'), ok = 0, errs = [];
  const send = async (fd) => { const r = await fetch('admin.php', {method: 'POST', body: fd, credentials: 'same-origin'}); return r.json(); };
  try {
    for (let i = 0; i < files.length || (i === 0); i += BATCH) {
      const fd = new FormData(); for (const [k, v] of base) fd.append(k, v);
      if (i === 0 && back && back.files[0]) fd.append('back', back.files[0]);
      if (id) { fd.set('do', 'upload'); fd.set('id', id); }
      files.slice(i, i + BATCH).forEach(f => fd.append('faces[]', f));
      msg.textContent = 'Subiendo ' + Math.min(i + BATCH, files.length) + ' de ' + files.length + '…';
      const j = await send(fd);
      if (j.error) throw new Error(j.error);
      id = j.id; ok += j.ok; errs = errs.concat(j.errs || []);
    }
    msg.textContent = 'Listo: ' + ok + ' imágenes guardadas.' + (errs.length ? ' Con problemas: ' + errs.join(' · ') : '');
    setTimeout(() => { location.href = 'admin.php#' + id; location.reload(); }, errs.length ? 4000 : 900);
  } catch (err) { msg.textContent = 'Error: ' + err.message; btn.disabled = false; }
}));
</script></body></html>
<?php }
