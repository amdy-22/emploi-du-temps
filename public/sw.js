/* Service worker : appli installable + consultation hors ligne des pages déjà visitées. */
const STATIC = 'edt-static-v7';
const PAGES = 'edt-pages-v7';
// Mis en cache sans numéro de version : les pages demandent assets/app.js?v=<date du fichier>,
// retrouvé hors ligne grâce à ignoreSearch
const ASSETS = ['assets/style.css', 'assets/app.js', 'assets/theme.js', 'assets/icons/icon-192.png', 'offline.html'];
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
        .catch(() => caches.match(req, { ignoreSearch: true }))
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

/* ---------- Notifications (rappels) ---------- */
self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) { d = { body: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.title || 'Mon Emploi du Temps', {
    body: d.body || '',
    icon: 'assets/icons/icon-192.png',
    badge: 'assets/icons/icon-192.png',
    tag: d.tag || undefined,
    renotify: !!d.tag,
    data: { url: d.url || './' },
  }));
});

// Toucher la notification ouvre le créneau (ou remet l'onglet déjà ouvert au premier plan)
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL(e.notification.data && e.notification.data.url ? e.notification.data.url : './', self.registration.scope).href;
  e.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const c of list) {
        if (c.url === url && 'focus' in c) return c.focus();
      }
      return self.clients.openWindow(url);
    })
  );
});

