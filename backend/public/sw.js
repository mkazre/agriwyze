// Shows notifications when no page is open. It keeps no pages and no data.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('push', e => {
  let d = {};
  try { d = e.data.json(); } catch { /* shown without words */ }
  e.waitUntil(self.registration.showNotification(d.title || 'Agriwyze', { body: d.body || '', icon: '/apple-touch-icon.png', badge: '/favicon.png', tag: d.tag, data: { url: d.url || '/admin' } }));
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const to = new URL(e.notification.data?.url || '/admin', self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async all => {
    const open = all.find(c => new URL(c.url).origin === new URL(to).origin);
    if (open) { await open.focus(); return open.navigate(to).catch(() => self.clients.openWindow(to)); }
    return self.clients.openWindow(to);
  }));
});
