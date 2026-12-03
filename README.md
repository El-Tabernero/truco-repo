# Truco Online

Truco argentino 1v1: contra un bot (todo en el navegador) u **online contra un amigo** con salas por link. El modo online corre en un hosting compartido común: PHP 8 + MySQL, sin WebSockets.

## Qué tiene

- Reglas sin flor: envido, real envido y falta envido; truco, retruco y vale cuatro; "el envido está primero"; pardas; irse al mazo.
- Partidas a 15 o a 30 (malas y buenas).
- Bot que canta, acepta, sube y blufea.
- Cantar por voz en Chrome o Edge (Web Speech API, español de Argentina).
- Animaciones de reparto, selección, cartas que vuelan a la mesa y puntaje con fósforos.
- Tres reversos de mazo (Clásico, Pampa y Noche) como prueba de las skins.
- Se instala como app (PWA): ícono en el celular, pantalla completa y modo contra el bot sin conexión.

## Cómo funciona el online

- Un jugador crea una sala y comparte el link (`?sala=CODIGO`). El otro entra con un apodo.
- El servidor reparte y guarda las cartas: cada jugador recibe solo su mano, así que no se puede hacer trampa mirando el código.
- Cada cliente consulta el estado una vez por segundo (*polling*). Para un juego por turnos alcanza y funciona en hosting compartido.
- Si alguien recarga o se le corta, vuelve al mismo link y sigue la partida.
- La mano siguiente arranca cuando los dos tocan "Siguiente mano" o pasan 12 segundos.

## Estructura

| Archivo | Qué es |
|---|---|
| `index.html` | El juego: interfaz, modo contra el bot y cliente online. Las imágenes van embebidas. |
| `api.php` | API de salas: crear, unirse, estado y jugadas. Crea su tabla sola la primera vez. |
| `lib/truco.php` | Motor de reglas en el servidor (mismas reglas que el modo bot). |
| `manifest.webmanifest`, `sw.js`, `icons/` | Lo que la hace instalable como app y le permite abrir sin conexión. |
| `config.sample.php` | Plantilla de configuración de la base de datos. |
| `tests/rules_test.php` | Tests del motor: casos fijos y miles de partidas al azar (`php tests/rules_test.php`). |
| `assets/fondo-mesa.webp` | Fondo de la mesa (fuente de la imagen embebida). |
| `assets/marcador.webp` | Placa del marcador (fuente de la imagen embebida). |
| `docs/game-brief.md` | Brief de una página del proyecto: MVP, alcance y orden de construcción. |

## Probarlo en tu compu

- Solo contra el bot: abrí `index.html` en el navegador.
- Online: copiá `config.sample.php` como `config.php` con la línea de SQLite, corré `php -S localhost:8000` en esta carpeta y abrí `http://localhost:8000` en dos navegadores.

## Publicarlo

1. Subí todos los archivos a la carpeta del subdominio (o clonalos con Git desde el hosting).
2. Listo. Sin configuración usa una base SQLite que se crea sola en `data/` (bloqueada al público).
3. Para más jugadores al mismo tiempo, pasá a MySQL: creá la base y copiá `config.sample.php` como `config.php` con sus datos. `config.php` no se sube a GitHub.
