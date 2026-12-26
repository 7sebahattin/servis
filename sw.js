/* Okul Servisi Takip — Service Worker (PWA) */
const CACHE_NAME = 'servis-takip-v2';
const STATIC_ASSETS = [
  'offline.html',
  'manifest.json',
  'assets/css/app.css',
  'assets/js/app.js',
  'assets/js/whatsapp_paylas.js',
  'assets/icons/logo.png',
  'assets/icons/kayit.png',
  'assets/icons/tahsilat.png',
  'assets/icons/liste.png',
  'assets/icons/ozet.png',
  'assets/icons/rapor.png',
  'assets/icons/tanimlamalar.png',
  'assets/icons/icon-192.png',
  'assets/icons/icon-512.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return Promise.allSettled(
        STATIC_ASSETS.map((url) =>
          cache.add(new Request(url, { cache: 'reload' })).catch(() => null)
        )
      );
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // API istekleri asla önbelleğe alınmaz
  if (url.pathname.includes('/api/')) return;

  // Oturum çıkışı ve kurulum doğrudan ağdan
  if (url.pathname.endsWith('/logout.php') || url.pathname.endsWith('/kurulum.php')) return;

  // HTML / PHP gezinme istekleri: önce ağ, yoksa offline.html
  if (req.mode === 'navigate' || url.pathname.endsWith('.php') || url.pathname === '/') {
    event.respondWith(
      fetch(req).catch(() => caches.match('offline.html'))
    );
    return;
  }

  // Statik varlıklar: önce cache, yoksa ağ ve cache'e ekle
  event.respondWith(
    caches.match(req).then((cached) => {
      const networkFetch = fetch(req)
        .then((res) => {
          if (res && res.status === 200 && res.type === 'basic') {
            const clone = res.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, clone)).catch(() => null);
          }
          return res;
        })
        .catch(() => cached || caches.match('offline.html'));
      return cached || networkFetch;
    })
  );
});
