/**
 * Khetla — Service Worker v1
 * Caches app shell for offline use. Network-first for API/PHP, cache-first for assets.
 */

const CACHE_NAME   = 'khetla-v1';
const SHELL_ASSETS = [
  '/khetla/assets/css/main.css',
  '/khetla/assets/css/dashboard.css',
  '/khetla/assets/js/app.js',
  '/khetla/assets/js/charts.js',
  '/khetla/assets/js/barcode.js',
  'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap',
  'https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.31.0/dist/tabler-icons.min.css',
  'https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js',
];

// Install: pre-cache shell assets
self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => {
      return Promise.allSettled(
        SHELL_ASSETS.map(url => cache.add(url).catch(() => {}))
      );
    }).then(() => self.skipWaiting())
  );
});

// Activate: remove old caches
self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

// Fetch: network-first for PHP/API, cache-first for static assets
self.addEventListener('fetch', event => {
  const url = new URL(event.request.url);

  // Skip non-GET and cross-origin non-CDN requests
  if (event.request.method !== 'GET') return;

  const isCDN    = url.hostname.includes('googleapis.com') || url.hostname.includes('jsdelivr.net');
  const isAsset  = url.pathname.match(/\.(css|js|png|jpg|svg|woff2?|ttf)$/);
  const isAPI    = url.pathname.startsWith('/khetla/api/');
  const isPHP    = url.pathname.endsWith('.php');

  if (isCDN || (isAsset && !isPHP)) {
    // Cache-first for static assets and CDN
    event.respondWith(
      caches.match(event.request).then(cached => {
        if (cached) return cached;
        return fetch(event.request).then(resp => {
          if (resp && resp.status === 200) {
            const clone = resp.clone();
            caches.open(CACHE_NAME).then(cache => cache.put(event.request, clone));
          }
          return resp;
        }).catch(() => cached);
      })
    );
  } else if (!isAPI && !isPHP) {
    // Cache-first for other static
    event.respondWith(
      caches.match(event.request).then(r => r || fetch(event.request))
    );
  }
  // PHP pages and API: let pass through (network only, no caching)
});
