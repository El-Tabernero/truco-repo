<?php
// Copiá este archivo como config.php (no se sube a GitHub) y completá los datos de la base MySQL de Hostinger.
// En Hostinger el host es 127.0.0.1 desde el propio servidor.
return [
    'dsn'  => 'mysql:host=127.0.0.1;port=3306;dbname=NOMBRE_DE_LA_BASE;charset=utf8mb4',
    'user' => 'USUARIO_DE_LA_BASE',
    'pass' => 'CONTRASEÑA_DE_LA_BASE',
];
// Para probar en tu compu sin MySQL:  return ['dsn' => 'sqlite:' . __DIR__ . '/data/truco.sqlite'];
