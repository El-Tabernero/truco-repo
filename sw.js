// Service worker: la app abre rápido y sin conexión se puede jugar contra el bot.
// La página se busca primero en la red (para recibir actualizaciones) y la API nunca se guarda en caché.
const CACHE = 'truco-v7';
const IMG_CACHE = 'truco-img-v1';
const IMG_MAX = 80; // tope de imágenes de mazos en caché (se van borrando las más viejas)
const SHELL = [
  './', './index.html', './manifest.webmanifest',
  './icons/icon-192.png', './icons/icon-512.png',
  './assets/fondo-mesa.webp', './assets/marcador.webp',
  './js/fx.js'
];

async function trimImages() {
  try {
    const c = await caches.open(IMG_CACHE);
    const keys = await c.keys();
    if (keys.length > IMG_MAX) {
      for (const k of keys.slice(0, keys.length - IMG_MAX)) await c.delete(k);
    }
  } catch (_) {}
}

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys()
    .then(ks => Promise.all(ks.filter(k => k !== CACHE && k !== IMG_CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.endsWith('api.php')) return;

  if (e.request.mode === 'navigate') {
    e.respondWith(fetch(e.request).then(r => { const copy = r.clone(); caches.open(CACHE).then(c => c.put('./index.html', copy)); return r; })
      .catch(() => caches.match('./index.html')));
    return;
  }

  // Imágenes de mazos: caché con tope, para no llenar el celular al probar muchos mazos.
  if (/\.(?:webp|png|jpe?g|gif|svg)$/i.test(url.pathname)) {
    e.respondWith(caches.match(e.request).then(hit => hit || fetch(e.request).then(r => {
      if (r.ok) { const copy = r.clone(); caches.open(IMG_CACHE).then(c => c.put(e.request, copy).then(trimImages)); }
      return r;
    })));
    return;
  }

  e.respondWith(caches.match(e.request).then(hit => hit || fetch(e.request).then(r => {
    if (r.ok) { const copy = r.clone(); caches.open(CACHE).then(c => c.put(e.request, copy)); }
    return r;
  })));
});
