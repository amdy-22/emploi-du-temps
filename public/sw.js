/* Service worker : appli installable + consultation hors ligne des pages déjà visitées. */
const STATIC = 'edt-static-v4';
const PAGES = 'edt-pages-v4';
const ASSETS = ['assets/style.css?v=2', 'assets/app.js?v=2', 'assets/icons/icon-192.png', 'offline.html'];
// Pages d'agenda consultables hors ligne (jamais les formulaires ni les pages de compte)
const OFFLINE_PAGES = /\/(week|day|month|list|tasks)(\.php)?(\?|$)/;

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(STATIC).then((c) => c.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== STATIC && k !== PAGES).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('message', (e) => {
  if (e.data === 'clear-pages') caches.delete(PAGES);
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin || url.pathname.includes('/api/')) return;

  // Fichiers statiques : réseau d'abord (pour toujours avoir la dernière version),
  // copie en cache pour le hors ligne
  if (url.pathname.includes('/assets/')) {
    e.respondWith(
      fetch(req)
        .then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(STATIC).then((c) => c.put(req, copy));
          }
          return res;
        })
        .catch(() => caches.match(req))
    );
    return;
  }

  // Pages : réseau d'abord, copie en cache pour le hors ligne
  if (req.mode === 'navigate') {
    e.respondWith(
      fetch(req)
        .then((res) => {
          if (res.ok && !res.redirected && OFFLINE_PAGES.test(url.pathname + url.search)) {
            const copy = res.clone();
            caches.open(PAGES).then((c) => c.put(req, copy));
          }
          return res;
        })
        .catch(() => caches.match(req, { ignoreVary: true })
          .then((hit) => hit || caches.match(req.url.split('?')[0]))
          .then((hit) => hit || caches.match('offline.html')))
    );
  }
});
