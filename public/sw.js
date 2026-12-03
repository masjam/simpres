const CACHE_NAME = 'sim-kiosk-v1';
const KIOSK_SHELL_URLS = ['/kiosk', '/manifest.webmanifest', '/favicon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) => cache.addAll(KIOSK_SHELL_URLS).catch(() => undefined))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Never cache API endpoints in the Service Worker
    if (url.pathname.startsWith('/api/')) {
        return;
    }

    // Cache-first for Vite build assets and PWA manifest/icons
    if (
        url.pathname.startsWith('/build/') ||
        url.pathname === '/manifest.webmanifest' ||
        url.pathname === '/favicon.svg'
    ) {
        event.respondWith(
            caches.match(request).then((cached) => {
                if (cached) {
                    return cached;
                }

                return fetch(request).then((response) => {
                    if (response.ok) {
                        const clone = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(request, clone));
                    }

                    return response;
                });
            }),
        );
        return;
    }

    // Network-first with offline cache fallback for /kiosk shell
    if (url.pathname === '/kiosk' && request.mode === 'navigate') {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response.ok) {
                        const clone = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put('/kiosk', clone));
                    }

                    return response;
                })
                .catch(() => caches.match('/kiosk')),
        );
    }
});
