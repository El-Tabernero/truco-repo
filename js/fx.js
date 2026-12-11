/*
 * Registro de efectos cosméticos del truco.
 *
 * La idea es que el juego solo pida "tocá el slot slam" o "tocá el emote nudge".
 * Qué se ve lo decide este registro. Así se pueden sumar gestos gratis, de temporada
 * o premium (más escandalosos) sin tocar la lógica del juego ni el servidor.
 *
 * Uso:
 *   FX.register('slam', 'basic', { label: 'Golpe de mesa', tier: 0, play(ctx) { ... } });
 *   FX.register('slam', 'fuego', { label: 'Mesa en llamas', tier: 2, play(ctx) { ... } });
 *   FX.set('slam', 'fuego');          // elección del jugador (se guarda local)
 *   FX.play('slam', { level: 3 });    // el juego dispara el gesto elegido
 *   FX.play('emote', { id: 'nudge', by: 0 }); // gestos puntuales con id propio
 *
 * `tier` es solo una etiqueta para ordenar la tienda: 0 = gratis, 1/2 = cosmético.
 * Este archivo no conoce el DOM del juego: cada `play` recibe lo que necesita en `ctx`.
 */
(function (global) {
  'use strict';

  var slots = new Map();   // slot -> Map(id -> definición)
  var chosen = {};         // slot -> id elegido

  function storeKey(slot) { return 'truco-fx-' + slot; }

  function loadChoice(slot) {
    try {
      var v = localStorage.getItem(storeKey(slot));
      return v || '';
    } catch (_) { return ''; }
  }

  function register(slot, id, def) {
    if (!slot || !id) return api;
    if (!slots.has(slot)) slots.set(slot, new Map());
    var entry = Object.assign({ id: id, slot: slot, tier: 0 }, def || {});
    slots.get(slot).set(id, entry);
    if (!chosen[slot]) chosen[slot] = loadChoice(slot) || 'basic';
    return api;
  }

  function set(slot, id) {
    var m = slots.get(slot);
    if (!m || !m.has(id)) return false;
    chosen[slot] = id;
    try { localStorage.setItem(storeKey(slot), id); } catch (_) {}
    return true;
  }

  function get(slot) {
    return chosen[slot] || 'basic';
  }

  function play(slot, ctx) {
    var m = slots.get(slot);
    if (!m) return false;
    var id = (ctx && ctx.id) || get(slot);
    var def = m.get(id) || m.get('basic');
    if (!def || typeof def.play !== 'function') return false;
    try { def.play(ctx || {}); } catch (_) { /* un cosmético nunca rompe la partida */ }
    return true;
  }

  function list(slot) {
    var m = slots.get(slot);
    return m ? Array.from(m.keys()) : [];
  }

  var api = { register: register, set: set, get: get, play: play, list: list };
  global.FX = api;
})(window);
