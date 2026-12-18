// LoyaltyStamp service worker: offline shell + web-push notifications.
const CACHE = 'stampgrowth-v3';
const SHELL = ['/wallet', '/assets/css/app.css', '/assets/js/app.js', '/assets/icon-192.png', '/manifest.json'];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (event.request.method !== 'GET' || url.pathname.startsWith('/api/')) return;
  // Live per-customer JSON must never come from (or land in) the cache.
  if (['/wallet/notifications.json', '/wallet/qr-token', '/wallet/nearby'].includes(url.pathname)) return;
  event.respondWith(
    fetch(event.request)
      .then((response) => {
        if (response.ok && url.origin === location.origin) {
          const copy = response.clone();
          caches.open(CACHE).then((cache) => cache.put(event.request, copy));
        }
        return response;
      })
      .catch(() => caches.match(event.request).then((cached) => cached || caches.match('/wallet')))
  );
});

self.addEventListener('push', (event) => {
  // Lock-screen notification: title/body/icon/badge/vibrate/tag + deep link.
  let payload = {
    title: 'StampGrowth',
    body: 'You have a new loyalty update.',
    icon: '/assets/icon-192.png',
    badge: '/assets/icon-192.png',
    vibrate: [200, 100, 200],
    tag: 'stampgrowth',
    data: { url: '/wallet' }
  };
  const show = () => self.registration.showNotification(payload.title, {
    body: payload.body,
    icon: payload.icon || '/assets/icon-192.png',
    badge: payload.badge || '/assets/icon-192.png',
    vibrate: payload.vibrate || [200, 100, 200],
    tag: payload.tag || 'stampgrowth',
    renotify: true,
    data: { url: (payload.data && payload.data.url) || payload.url || '/wallet' }
  });
  if (event.data) {
    try {
      const data = event.data.json();
      payload = Object.assign(payload, data);
      event.waitUntil(show());
      return;
    } catch (e) { /* tickle push: fetch latest notification below */ }
  }
  event.waitUntil(
    fetch('/wallet/notifications.json')
      .then((r) => r.json())
      .then((d) => {
        if (d.notifications && d.notifications[0]) {
          payload.title = d.notifications[0].title || payload.title;
          payload.body = d.notifications[0].body || payload.body;
          if (d.notifications[0].type) payload.tag = d.notifications[0].type;
        }
      })
      .catch(() => {})
      .then(show)
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = (event.notification.data && event.notification.data.url) || '/wallet';
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const client of list) {
        if ('focus' in client) { client.navigate(url); return client.focus(); }
      }
      return clients.openWindow(url);
    })
  );
});
