/*
 * Service Worker nur für Lager-Benachrichtigungen (Anzeige und Klick).
 * Kein Caching und kein Abfangen von Anfragen.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/lager/angebote', self.location.origin);

    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const existing = windows.find((client) => new URL(client.url).origin === target.origin);

        if (existing) {
            await existing.focus();
            return existing.navigate ? existing.navigate(target.href) : undefined;
        }

        return self.clients.openWindow(target.href);
    })());
});
