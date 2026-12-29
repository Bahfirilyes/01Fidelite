/* 01Fidélité : affiche les notifications envoyées par le commerce et ouvre la carte au clic. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

// Pages de la carte : réseau d'abord, dernière version gardée pour l'ouvrir sans connexion.
// (Un gestionnaire « fetch » est aussi exigé par les anciens Chrome et d'autres navigateurs Android
// pour proposer l'installation sur l'écran d'accueil.)
const CACHE = 'carte-v1';
self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET' || req.mode !== 'navigate' || !new URL(req.url).pathname.includes('/k/')) return;
    e.respondWith(fetch(req).then((res) => {
        if (res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(req.url.split('?')[0], copy)).catch(() => {});
        }
        return res;
    }).catch(() => caches.match(req.url.split('?')[0]).then((r) => r || Response.error())));
});

self.addEventListener('push', (e) => {
    let d = {};
    try { d = e.data ? e.data.json() : {}; } catch { d = { body: e.data && e.data.text() }; }
    e.waitUntil(self.registration.showNotification(d.title || 'Carte de fidélité', {
        body: d.body || '',
        icon: d.icon,
        badge: d.icon,
        tag: d.tag,
        renotify: true,
        data: { url: d.url || '/' },
    }));
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const url = e.notification.data && e.notification.data.url;
    e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        for (const c of list) if (url && c.url.startsWith(url) && 'focus' in c) return c.focus();
        return self.clients.openWindow(url || '/');
    }));
});
