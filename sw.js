const CACHE_VERSION = 'portal-cliente-v1.0.1';
const CACHE_STATIC = `${CACHE_VERSION}-static`;
const CACHE_RUNTIME = `${CACHE_VERSION}-runtime`;
const OFFLINE_URL = '/portal-cliente/offline.html';

const PRECACHE_URLS = [
  '/portal-cliente/manifest.json',
  '/portal-cliente/assets/img/icon-192.png',
  '/portal-cliente/assets/img/icon-512.png',
  OFFLINE_URL,
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_STATIC).then((cache) => cache.addAll(PRECACHE_URLS))
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => ![CACHE_STATIC, CACHE_RUNTIME].includes(key))
          .map((key) => caches.delete(key))
      )
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);

  if (!url.pathname.startsWith('/portal-cliente/')) return;
  if (url.pathname.startsWith('/portal-cliente/api/')) return;

  // Navegacoes: rede primeiro para manter sessao/HTML sempre atual.
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request)
        .then((response) => {
          const responseClone = response.clone();
          caches.open(CACHE_RUNTIME).then((cache) => cache.put(request, responseClone));
          return response;
        })
        .catch(async () => {
          const cache = await caches.open(CACHE_RUNTIME);
          const cachedPage = await cache.match(request);
          if (cachedPage) return cachedPage;
          return caches.match(OFFLINE_URL);
        })
    );
    return;
  }

  // Assets estaticos: cache-first com atualizacao em background.
  if (
    request.destination === 'style' ||
    request.destination === 'script' ||
    request.destination === 'image' ||
    url.pathname.includes('/build/') ||
    url.pathname.includes('/assets/')
  ) {
    event.respondWith(
      caches.match(request).then((cached) => {
        const networkFetch = fetch(request)
          .then((response) => {
            if (response && response.ok) {
              const responseClone = response.clone();
              caches.open(CACHE_RUNTIME).then((cache) => cache.put(request, responseClone));
            }
            return response;
          })
          .catch(() => cached);

        return cached || networkFetch;
      })
    );
  }
});

self.addEventListener('push', (event) => {
  let data = {};
  try {
    data = event.data ? event.data.json() : {};
  } catch (_) {
    data = {};
  }

  const title = String(data.title || 'Portal do Cliente');
  const options = {
    body: String(data.body || 'Voce recebeu uma nova atualizacao.'),
    icon: '/portal-cliente/assets/img/icon-192.png',
    badge: '/portal-cliente/assets/img/notification-badge-96.png',
    data: {
      url: String(data.url || '/portal-cliente/painel-modern.php'),
    },
    tag: String(data.tag || 'portal-cliente-notificacao'),
    renotify: false,
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = String(event.notification?.data?.url || '/portal-cliente/painel-modern.php');

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if (client.url.includes('/portal-cliente/') && 'focus' in client) {
          client.navigate(targetUrl);
          return client.focus();
        }
      }

      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
      return undefined;
    })
  );
});
