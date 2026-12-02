# Game Brief: Truco Online *(provisional)*

## In your words
Truco argentino online con reglas estrictas, mazos de diseño como skins (no pay to win), modos casual, clasificatoria y "Duelo de apuestas", y moneda propia recargable. *(tomado del doc de arquitectura y de la charla; no son palabras textuales de Fer)*

After brief: "Si" — aprobó el brief y que el Avoid diga "Nada de pay to win: pagar solo cambia el look del mazo".

**Pitch:** El truco de la mesa del club, en el celular: cantás en voz alta y el juego te escucha.

**Genre:** juego de cartas multijugador online (truco argentino)

**Controls:** tocar una carta para jugarla; botones de canto siempre visibles; cantar por voz es opcional.

**Question:** ¿una partida 1v1 online, con las reglas completas y los cantos por voz, se siente como jugar en una mesa real? *(guessed)*

**Hooks:** cantos detectados por voz; voz en la mesa como en la vida real; mazos coleccionables sin ventaja de juego.

**Intent:** needs 2 players (you said: online contra personas reales)

## Look and references
- Look: paño de mesa verde, cartas españolas grandes y legibles, avatares que se iluminan al hablar; el mazo (skin) es lo que más se luce. *(guessed)*
- References: Truco Blyts / La Gran Truco (lo que el público ya conoce), Clash Royale (skins y ranking sin pay to win). *(guessed)*
- View: 2D · Camera: mesa vista desde arriba, tu mano abajo.

## First minute
Entrás, tocás "Jugar" y en segundos te toca un rival. Te reparten tres cartas, el reloj marca tu turno, aparece "¿Cantás envido?". Decís "envido" en voz alta, el cartel se ilumina y el rival responde "quiero": ahí paga el gancho. *(guessed)*

## Challenge
Desde la primera mano el rival es una persona real; perder en clasificatoria baja el ELO; después aparecen divisiones y temporadas. *(guessed)*

## Core loop
- Jugar una partida (15 o 30 puntos)
- Ganar ELO y subir de división
- Lucir o comprar mazos
- Desafiar a un amigo a la revancha

## Goal & fail state
- Ganar la partida llegando a 15 o 30 puntos; se pierde si el rival llega primero o si te vas al mazo.

## Features
- [ ] Motor de reglas completo en el servidor: envido, flor opcional, truco, bazas, parda, puntaje
- [ ] Mesa 1v1 online en tiempo real con reloj por jugada y reconexión
- [ ] Cantos con botones y por voz (Vosk, gramática cerrada)
- [ ] Voz en la mesa (LiveKit), con silenciar y reportar
- [ ] Cuentas, amigos, estados en línea y desafío directo
- [ ] Clasificatoria con ELO
- [ ] Tienda de mazos (premium; Play Billing / Apple / Mercado Pago)

## Your systems
- Reglas de truco · in the slice
- Cantos por voz · in the slice
- Voz en la mesa · thin stand-in *(guessed)*
- Clasificatoria · thin stand-in *(guessed)*
- Skins y tienda · thin stand-in *(guessed)*
- 2v2 y 3v3 · later *(guessed)*
- Duelo de fichas · later
- Regalos y mercado interno · later
- Chat · later *(guessed)*

## Keep
-

## Avoid
- Nada de pay to win: pagar solo cambia el look del mazo
- Que la plata salga del juego (premium nunca se convierte en dinero)
- Canal de voz privado por equipo

## Out of scope
- 2v2 y 3v3 *(guessed: el MVP es solo 1v1)*
- Duelo de fichas (necesita revisión legal)
- Conversión de victorias a premium, regalos y mercado interno
- Chat de texto, grupos y clubes

## Build order
1. Motor de reglas con tests + una mano 1v1 contra un bot
2. 1v1 online por WebSocket (Colyseus)
3. Cantos por voz (el riesgo técnico más grande)
4. Voz en la mesa
5. Cuentas, amigos y desafíos
6. Clasificatoria
7. Tienda de mazos

---
**Kill condition:** si en la beta los cantos por voz fallan más que los botones, la voz queda como opcional y deja de ser el gancho. *(guessed)*

**Who it's for / what they feel:** truqueros argentinos que extrañan la mesa con amigos; picardía, gritar "¡quiero retruco!" y la revancha.

**Games you love / don't:** *(a completar por Fer)*
