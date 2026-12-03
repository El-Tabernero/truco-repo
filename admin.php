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
function back_to(string $q = ''): void { header('Location: admin.php' . $q); exit; }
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
            flash('Listo, ya podés subir tus mazos.'); back_to();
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
if ($action === 'logout') { check_csrf(); session_destroy(); back_to(); }
if (empty($_SESSION['ok'])) {
    $err = '';
    if ($action === 'login') {
        check_csrf();
        if (password_verify((string)($_POST['pass'] ?? ''), $A['hash'])) { session_regenerate_id(true); $_SESSION['ok'] = true; back_to(); }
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
        $skin = ['id' => slug($name), 'name' => $name, 'back' => null, 'faces' => [], 'active' => empty($_POST['hidden']), 'created' => time()];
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
$list = skins_load();
page('Panel de mazos', function () use ($list) { ?>
  <div class="top"><h1>Panel de mazos</h1>
    <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="do" value="logout"><button class="ghost">Salir</button></form></div>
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
