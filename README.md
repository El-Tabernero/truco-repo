# Truco Online

Prototipo de truco argentino 1v1 contra un bot, hecho en un solo archivo HTML. Corre entero en el navegador, sin servidor.

**En vivo:** https://truco.hulepro.com

## Qué tiene

- Reglas sin flor: envido, real envido y falta envido; truco, retruco y vale cuatro; "el envido está primero"; pardas; irse al mazo.
- Partidas a 15 o a 30 (malas y buenas).
- Bot que canta, acepta, sube y blufea.
- Cantar por voz en Chrome o Edge (Web Speech API, español de Argentina).
- Animaciones de reparto, selección, cartas que vuelan a la mesa y puntaje con fósforos.
- Tres reversos de mazo (Clásico, Pampa y Noche) como prueba de las skins.

## Estructura

| Archivo | Qué es |
|---|---|
| `index.html` | El juego completo. Las imágenes van embebidas, así que se publica solo este archivo. |
| `assets/fondo-mesa.webp` | Fondo de la mesa (fuente de la imagen embebida). |
| `assets/marcador.webp` | Placa del marcador (fuente de la imagen embebida). |
| `docs/game-brief.md` | Brief de una página del proyecto: MVP, alcance y orden de construcción. |

## Probarlo

Abrí `index.html` en el navegador. No necesita instalar nada.

## Publicarlo

Es un sitio estático: alcanza con subir `index.html` a la carpeta del subdominio (`public_html/truco` en Hostinger).
