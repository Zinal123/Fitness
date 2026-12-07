/*
 * Makes the site installable and shows a plain "you are offline" page when there is no connection.
 *
 * Signed-in pages are NEVER stored on the device: they hold health, payment and identity details, and phones and
 * computers get shared. Only the offline page and its icon are kept. Change VERSION when either of them changes.
 */
const VERSION = 'offline-v1';
const OFFLINE_PAGE = 'offline.html';
const KEEP = [OFFLINE_PAGE, 'icons/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(KEEP)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((names) => Promise.all(names.filter((name) => name !== VERSION).map((name) => caches.delete(name))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    // Only whole pages need a fallback. Everything else (forms, files, video, scripts) goes to the network untouched.
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
        return;
    }

    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE_PAGE)));
});
