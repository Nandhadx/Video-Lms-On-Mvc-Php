// Push notifications only: nothing is cached, so pages are never stale.
const root = new URL('./', self.location).href;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data.json(); } catch (e) { /* show the generic notification */ }
  event.waitUntil(Promise.all([
    self.registration.showNotification(data.title || 'New notification', {
      body: data.body || '',
      icon: root + 'assets/images/icon-192.png',
      badge: root + 'assets/images/badge-96.png',
      tag: 'lms-' + (data.id || Date.now()),
      data: { link: data.link || '' },
    }),
    self.clients.matchAll({ type: 'window' }).then((list) => list.forEach((c) => c.postMessage('lms-notification'))),
  ]));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = new URL(String(event.notification.data.link || '').replace(/^\/+/, ''), root).href;
  if (!url.startsWith(root)) return;
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    const open = list.find((c) => c.url === url);
    return open ? open.focus() : self.clients.openWindow(url);
  }));
});
