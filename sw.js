/* ServicePlan-BRA PWA Offline Shell Service Worker (Batch B10A) */
const CACHE_NAME = 'serviceplan-bra-shell-v20261224';
const APP_SHELL_URLS = [
  './',
  './dashboard.php',
  './index.html',
  './manifest.json',
  './scripts/auth-client.js',
  './scripts/rbac.js',
  './scripts/mobile-responsive.js',
  './scripts/vendor/qrcode-1.0.0.min.js',
  './assets/logogram-pt-bina-rekayasa-anugrah.png',
  './assets/logo-pt-bina-rekayasa-anugrah.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return Promise.allSettled(APP_SHELL_URLS.map((url) => cache.add(url)));
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Never cache authenticated API JSON responses; let client offline queue handle offline state
  if (url.pathname.includes('/api/')) return;

  // Network-first for HTML/PHP navigation, falling back to cached shell when 0% signal
  if (req.mode === 'navigate' || url.pathname.endsWith('.php') || url.pathname.endsWith('.html')) {
    event.respondWith(
      fetch(req)
        .then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((c) => c.put(req, copy));
          }
          return res;
        })
        .catch(() => caches.match(req).then((cached) => cached || caches.match('./dashboard.php')))
    );
    return;
  }

  // Cache-first for static assets (CSS, JS, images)
  event.respondWith(
    caches.match(req).then((cached) => {
      if (cached) return cached;
      return fetch(req).then((res) => {
        if (res && res.ok) {
          const copy = res.clone();
          caches.open(CACHE_NAME).then((c) => c.put(req, copy));
        }
        return res;
      });
    })
  );
});
