# Truco Online

Truco argentino 1v1: contra un bot (todo en el navegador) u **online contra un amigo** con salas por link. El modo online corre en un hosting compartido común: PHP 8 + MySQL, sin WebSockets.

## Qué tiene

- Reglas sin flor: envido, real envido y falta envido; truco, retruco y vale cuatro; "el envido está primero"; pardas; irse al mazo.
- Partidas a 15 o a 30 (malas y buenas).
- Bot que canta, acepta, sube y blufea.
- Cantar por voz en Chrome o Edge (Web Speech API, español de Argentina).
- Animaciones de reparto, selección, cartas que vuelan a la mesa y puntaje con fósforos.
- Tres reversos de mazo (Clásico, Pampa y Noche) como prueba de las skins.
- Mazos personalizados: desde `admin.php` subís el dorso y las caras de cada mazo, y los jugadores lo eligen al empezar.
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
| `index.html` | El juego: interfaz, modo contra el bot y cliente online. Las imágenes de mesa salen de `assets/`. |
| `js/fx.js` | Registro modular de gestos/cosméticos (golpe de mesa, apurar, etc.). |
| `api.php` | API de salas: crear, unirse, estado y jugadas. Crea su tabla sola la primera vez. |
| `lib/truco.php` | Motor de reglas en el servidor (mismas reglas que el modo bot). |
| `manifest.webmanifest`, `sw.js`, `icons/` | Lo que la hace instalable como app y le permite abrir sin conexión. |
| `admin.php`, `lib/skins.php` | Panel de mazos: subida de dorso y caras (se recortan a 2:3 y se guardan en `uploads/`). |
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

## Panel de mazos

1. Entrá a `admin.php`. La primera vez te pide un código de seguridad: está en `data/setup-code.txt` (se ve desde el administrador de archivos del hosting). Con ese código creás tu contraseña.
2. Creá un mazo con su dorso. Las caras son opcionales: nombralas con número y palo (`1-espada.png`, `12 de copas.jpg`) y podés elegir las 40 juntas.
3. Los mazos visibles aparecen en la pantalla de inicio del juego.

## Gestos y cosméticos (modular)

Los efectos viven en `js/fx.js`. El juego solo dispara un slot (`slam` al cantar truco, `emote` al apurar) y el registro decide qué se ve. Para sumar una variante:

```js
FX.register('slam', 'fuego', { label: 'Mesa en llamas', tier: 2, play(ctx) { /* ... */ } });
FX.set('slam', 'fuego'); // elección del jugador, se guarda en localStorage
```

`tier: 0` es gratis; `1`/`2` quedan como etiqueta para una futura tienda. Un cosmético nunca puede romper la partida: si falla, se ignora. En online, `api.php` solo retransmite un `id` corto; la validación de propiedad/precio queda para la capa de cuentas.

## Rendimiento (mobile)

- El HTML no lleva imágenes embebidas: el fondo y el marcador se cachean desde `assets/`.
- Solo se precarga el dorso del mazo elegido; las caras se piden a demanda y el service worker las guarda (con tope de 80).
- El halo del turno anima `opacity` en un pseudo-elemento, no `box-shadow` en loop.
- `render()` actualiza por zonas y no reconstruye el DOM si el HTML no cambió.
- El esquema de la base se verifica una sola vez por base; el poll sin cambios devuelve una respuesta mínima.
- “Modo liviano” desactiva 3D, brillos y blur; se activa solo en equipos de 2 GB/núcleos justos, o a mano.
