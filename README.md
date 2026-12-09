# Truco Online

Truco argentino 1v1: contra un bot (todo en el navegador), con un amigo por link, por desafío o con matchmaking. El modo online corre en un hosting compartido común: PHP 8 + MySQL, sin WebSockets.

## Qué tiene

- Reglas sin flor: envido, real envido y falta envido; truco, retruco y vale cuatro; "el envido está primero"; pardas; irse al mazo.
- Partidas a 15 o a 30 (malas y buenas).
- Bot que canta, acepta, sube y blufea.
- Cantar por voz en Chrome o Edge (Web Speech API, español de Argentina).
- Animaciones de reparto, selección, cartas que vuelan a la mesa y puntaje con fósforos.
- Invitado o cuenta: el invitado juega, pero para buscar amigos, recibir desafíos y usar cosméticos con cuenta tiene que registrarse.
- Logros online: ganá 3 partidas y desbloqueás el efecto **Halo**; ganá 3 al hilo y desbloqueás el mazo **Fuego** (para equiparlo necesitás cuenta).
- Matchmaking 1v1, buscador de amigos por usuario, desafíos y ranking semanal (cuentas registradas).
- Skins vectoriales (Clásico, Pampa, Noche, Fuego, Oro) y mazos personalizados desde `admin.php`.
- Tienda de cosméticos premium preparada; los pagos quedan para una próxima etapa.
- Se instala como app (PWA): ícono en el celular, pantalla completa y modo contra el bot sin conexión.

## Cómo funciona el online

- Un jugador crea una sala y comparte el link (`?sala=CODIGO`). El otro entra con su perfil.
- También hay **Buscar partida** (cola 1v1) y **Buscar amigo** (solo cuentas): el desafío crea la sala cuando el otro acepta.
- El servidor reparte y guarda las cartas: cada jugador recibe solo su mano, así que no se puede hacer trampa mirando el código.
- Cada cliente consulta el estado una vez por segundo (*polling*). Para un juego por turnos alcanza y funciona en hosting compartido.
- Si alguien recarga o se le corta, vuelve al mismo link y sigue la partida.
- La mano siguiente arranca cuando los dos tocan "Siguiente mano" o pasan 12 segundos.
- Los cosméticos viajan con la sala: cada jugador ve el dorso, las caras y el efecto del rival, además de su gesto de Truco.

## Cuentas, logros y ranking

- Al entrar se crea un **invitado** automáticamente. Si después se registra, la misma fila pasa a cuenta y conserva victorias, racha y cosméticos.
- Registro con usuario (para buscar) y contraseña; el email es opcional y sirve para entrar. El login acepta usuario o email.
- Los logros y el ranking se calculan solo con **partidas online**, nunca contra el bot.
- El ranking es **semanal**: +3 puntos por victoria, mínimo 5 partidas para entrar, desempate por racha. Solo cuentas registradas.
- Los cosméticos se guardan en el servidor (`owned`/`equipped`). El invitado ve los que requieren cuenta con el CTA para registrarse.
- Los gestos son modulares (`js/fx.js`): `slam` básico para Truco, `emote` para apurar, y variantes premium (`fuego`, `gold`) listas para la tienda.

## Estructura

| Archivo | Qué es |
|---|---|
| `index.html` | El juego: interfaz, modo contra el bot y cliente online. Las imágenes de mesa salen de `assets/`. |
| `js/fx.js` | Registro modular de gestos/cosméticos (golpe de mesa, apurar, etc.). |
| `api.php` | API de salas, perfiles, matchmaking, desafíos y ranking. Crea sus tablas sola la primera vez. |
| `lib/truco.php` | Motor de reglas en el servidor (mismas reglas que el modo bot). |
| `lib/players.php` | Invitados/cuentas, sesiones, progreso, logros y ranking semanal. |
| `lib/cosmetics.php` | Catálogo modular de cosméticos y validación de desbloqueo/equipado. |
| `manifest.webmanifest`, `sw.js`, `icons/` | Lo que la hace instalable como app y le permite abrir sin conexión. |
| `admin.php`, `lib/skins.php` | Panel de mazos: subida de dorso y caras (se recortan a 2:3 y se guardan en `uploads/`). |
| `config.sample.php` | Plantilla de configuración de la base de datos. |
| `tests/rules_test.php` | Tests del motor: casos fijos y miles de partidas al azar (`php tests/rules_test.php`). |
| `assets/fondo-mesa.webp` | Fondo de la mesa (se cachea como imagen aparte). |
| `assets/marcador.webp` | Placa del marcador (se cachea como imagen aparte). |
| `docs/game-brief.md` | Brief de una página del proyecto: MVP, alcance y orden de construcción. |

## Probarlo en tu compu

- Solo contra el bot: abrí `index.html` en el navegador.
- Online: copiá `config.sample.php` como `config.php` con la línea de SQLite, corré `php -S localhost:8000` en esta carpeta y abrí `http://localhost:8000` en dos navegadores (o uno normal y uno incógnito).
- Como invitado ya podés crear sala, jugar por link y buscar partida. Para **Buscar amigo**, desafiar y entrar al ranking, creá una cuenta desde **Perfil**.

## Publicarlo

1. Subí todos los archivos a la carpeta del subdominio (o clonalos con Git desde el hosting).
2. Listo. Sin configuración usa una base SQLite que se crea sola en `data/` (bloqueada al público).
3. Para más jugadores al mismo tiempo, pasá a MySQL: creá la base y copiá `config.sample.php` como `config.php` con sus datos. `config.php` no se sube a GitHub.

## Base de datos

| Tabla | Qué guarda |
|---|---|
| `truco_rooms` | Sala, estado de la partida, tokens y perfiles de cada asiento |
| `truco_players` | Invitados/cuentas, stats, racha, puntos semanales, cosméticos |
| `truco_sessions` | Sesiones de jugador (token hasheado y vencimiento) |
| `truco_weekly` | Puntos por semana para el ranking |
| `truco_queue` | Cola del buscador de partida |
| `truco_challenges` | Desafíos pendientes/aceptados entre cuentas |
| `truco_stats` | Contadores anónimos del panel |

La migración de esquema es automática: `lib/db.php` compara una versión y crea/actualiza las tablas una sola vez.

## Panel de mazos

1. Entrá a `admin.php`. La primera vez te pide un código de seguridad: está en `data/setup-code.txt` (se ve desde el administrador de archivos del hosting). Con ese código creás tu contraseña.
2. Creá un mazo con su dorso. Las caras son opcionales: nombralas con número y palo (`1-espada.png`, `12 de copas.jpg`) y podés elegir las 40 juntas.
3. Los mazos visibles aparecen en la pantalla de inicio del juego.

## Gestos y cosméticos (modular)

Los efectos viven en `js/fx.js`. El juego solo dispara un slot (`slam` al cantar truco, `emote` al apurar) y el registro decide qué se ve. Para sumar una variante:

```js
FX.register('slam', 'fuego', { label: 'Mesa en llamas', tier: 2, play(ctx) { /* ... */ } });
FX.set('slam', 'fuego'); // el perfil guarda la elección en el servidor; FX.set la cachea en el cliente
```

`tier: 0` es gratis; `1`/`2` son la etiqueta de premium/tienda. Un cosmético nunca puede romper la partida: si falla, se ignora. En online, el servidor manda el `id` equipado del jugador; el cliente solo lo dibuja. La propiedad y el precio se validan en la capa de cuentas/catálogo.

## Premium (scaffold)

La pantalla **Tienda** ya lista cosméticos premium con precio y estado (`Próximamente`), y el catálogo (`lib/cosmetics.php`) ya distingue `premium`/`tier`/`requires_account`. **No hay cobros reales todavía**: `a=buy` responde 501 a propósito. Cuando exista pasarela de pago, solo hay que otorgar el `id` en `owned` y el equipado ya funciona.

## Rendimiento (mobile)

- El HTML no lleva imágenes embebidas: el fondo y el marcador se cachean desde `assets/`.
- Solo se precarga el dorso del mazo elegido; las caras se piden a demanda y el service worker las guarda (con tope de 80).
- El halo del turno anima `opacity` en un pseudo-elemento, no `box-shadow` en loop.
- `render()` actualiza por zonas y no reconstruye el DOM si el HTML no cambió.
- El esquema de la base se verifica una sola vez por base; el poll sin cambios devuelve una respuesta mínima.
- “Modo liviano” desactiva 3D, brillos y blur; se activa solo en equipos de 2 GB/núcleos justos, o a mano.
