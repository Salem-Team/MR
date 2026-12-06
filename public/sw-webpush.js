self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))

self.addEventListener('push', (event) => {
  let data = {};
  try {
    data = event.data ? event.data.json() : {};
  } catch (_) {
    data = {};
  }

  event.waitUntil((async () => {
    let brandIcon = typeof data.icon === 'string' && data.icon ? data.icon : '';
    if (!brandIcon) {
      try {
        const response = await fetch('/branding/manifest.webmanifest', { cache: 'no-store' });
        const manifest = response.ok ? await response.json() : null;
        brandIcon = manifest?.notification_icon || manifest?.icons?.[0]?.src || '';
        data.badge = manifest?.notification_badge || '';
      } catch (_) {}
    }
    const title = typeof data.title === 'string' && data.title ? data.title : 'إشعار جديد';
    return self.registration.showNotification(title, {
      body: typeof data.body === 'string' && data.body ? data.body : 'لديك تحديث جديد في النظام',
      icon: brandIcon || '/branding/default-logo.svg',
      badge: data.badge || '/branding/default-favicon.svg',
      data: { url: (data.data && data.data.url) || '/notifications/history' },
      dir: 'rtl',
      lang: 'ar',
    });
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = event.notification?.data?.url || '/notifications/history';

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if ('focus' in client && client.url && client.url.includes(self.location.origin)) {
          client.navigate(targetUrl);
          return client.focus();
        }
      }
      if (clients.openWindow)
        return clients.openWindow(targetUrl);
      return null;
    }),
  );
});
