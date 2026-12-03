<?php
/**
 * Mazos personalizados (skins): dorso + hasta 40 caras por mazo.
 * Las imágenes se re-codifican con GD (a WebP 300x450) para que solo queden imágenes limpias en el servidor.
 * El listado vive en data/skins.json (carpeta bloqueada al público); las imágenes en uploads/skins/<id>/.
 */
const T_ROOT = __DIR__ . '/..';
const T_DATA = T_ROOT . '/data';
const T_UPLOADS = T_ROOT . '/uploads';
const T_SKINS = T_UPLOADS . '/skins';
const CARD_W = 300;
const CARD_H = 450;
const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

function t_ensure_dirs(): void {
    foreach ([T_DATA, T_UPLOADS, T_SKINS] as $d) if (!is_dir($d)) @mkdir($d, 0755, true);
    if (!is_file(T_DATA . '/.htaccess')) @file_put_contents(T_DATA . '/.htaccess', "Require all denied\n");
    if (!is_file(T_UPLOADS . '/.htaccess'))
        @file_put_contents(T_UPLOADS . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php\\d?|phtml|phar|pl|py|cgi|sh|html?|svg)$\">\n  Require all denied\n</FilesMatch>\n");
}

function skins_load(): array {
    $f = T_DATA . '/skins.json';
    if (!is_file($f)) return [];
    $j = json_decode((string)file_get_contents($f), true);
    return is_array($j) ? $j : [];
}
function skins_save(array $list): void {
    t_ensure_dirs();
    file_put_contents(T_DATA . '/skins.json', json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}
function skins_find(array $list, string $id): ?int {
    foreach ($list as $i => $s) if ($s['id'] === $id) return $i;
    return null;
}
/** Lo que ve el juego: mazos activos. Con $preview (sesión de admin) también los ocultos, marcados. */
function skins_public(bool $preview = false): array {
    $out = [];
    foreach (skins_load() as $s) {
        if (empty($s['back']) || (empty($s['active']) && !$preview)) continue;
        $faces = [];
        foreach ($s['faces'] ?? [] as $k => $f) $faces[$k] = 'uploads/skins/' . $s['id'] . '/' . $f;
        $out[] = ['id' => $s['id'], 'name' => $s['name'], 'back' => 'uploads/skins/' . $s['id'] . '/' . $s['back'], 'faces' => $faces, 'preview' => empty($s['active'])];
    }
    return $out;
}

/** "1-espada", "12 de copas", "Copa_12", "ancho espada 1.png" -> "1-espada". null si no se reconoce. */
function card_key_from_name(string $name): ?string {
    $n = mb_strtolower(pathinfo($name, PATHINFO_FILENAME));
    $n = strtr($n, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    if (!preg_match('/(espada|basto|oro|copa)/', $n, $m)) return null;
    $suit = $m[1];
    preg_match_all('/\d+/', $n, $nums);
    foreach ($nums[0] as $x) {
        $x = (int)$x;
        if (in_array($x, [1, 2, 3, 4, 5, 6, 7, 10, 11, 12], true)) return $x . '-' . $suit;
    }
    return null;
}

/** Valida y guarda una imagen subida recortada a 2:3. Devuelve el nombre de archivo o un mensaje de error. */
function save_card_image(array $file, string $dir, string $base) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return 'no se pudo subir (código ' . ($file['error'] ?? '?') . ')';
    if ($file['size'] > MAX_UPLOAD_BYTES) return 'pesa más de 8 MB';
    if (!is_uploaded_file($file['tmp_name'])) return 'archivo inválido';
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) return 'no es una imagen PNG, JPG, WebP o GIF';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
    if (!$src) return 'no se pudo leer la imagen';
    [$sw, $sh] = [imagesx($src), imagesy($src)];
    // recorte "cover" centrado a 2:3
    $scale = max(CARD_W / $sw, CARD_H / $sh);
    $cw = (int)round(CARD_W / $scale); $ch = (int)round(CARD_H / $scale);
    $sx = (int)max(0, ($sw - $cw) / 2); $sy = (int)max(0, ($sh - $ch) / 2);
    $dst = imagecreatetruecolor(CARD_W, CARD_H);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, CARD_W, CARD_H, $cw, $ch);
    $name = $base . '-' . substr(bin2hex(random_bytes(4)), 0, 6) . '.webp';
    $ok = function_exists('imagewebp') ? imagewebp($dst, $dir . '/' . $name, 86) : false;
    if (!$ok) { $name = preg_replace('/\.webp$/', '.png', $name); $ok = imagepng($dst, $dir . '/' . $name, 6); }
    imagedestroy($src); imagedestroy($dst);
    return $ok ? $name : 'no se pudo guardar';
}
function rrmdir(string $d): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) if ($f !== '.' && $f !== '..') { $p = "$d/$f"; is_dir($p) ? rrmdir($p) : @unlink($p); }
    @rmdir($d);
}
