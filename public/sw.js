const CACHE_PREFIX = 'fastcargo-static-';
const CACHE_NAME = CACHE_PREFIX + 'v2';
const OFFLINE_URL = '/offline';
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/assets/icons/fastcargo-icon.svg',
    '/assets/icons/icon-192.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys.filter((key) => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME).map((key) => caches.delete(key))
                )
            )
            .then(() => self.clients.claim())
    );
});

function isStaticAsset(pathname) {
    return (
        pathname.startsWith('/build/') ||
        pathname.startsWith('/assets/') ||
        pathname === '/manifest.webmanifest' ||
        pathname === OFFLINE_URL
    );
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Never intercept or cache API calls, Livewire updates, or auth endpoints.
    if (
        url.pathname.startsWith('/api/') ||
        url.pathname.startsWith('/livewire/') ||
        url.pathname.startsWith('/sanctum/')
    ) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => {
                const cache = await caches.open(CACHE_NAME).catch(() => null);
                const fallback = await cache?.match(OFFLINE_URL);
                return fallback || Response.error();
            })
        );
        return;
    }

    if (!isStaticAsset(url.pathname)) {
        return;
    }

    const isImmutableBuild = url.pathname.startsWith('/build/');
    event.respondWith(
        (async () => {
            const cache = await caches.open(CACHE_NAME).catch(() => null);
            const cached = await cache?.match(request);

            const fetchAndCache = async () => {
                const response = await fetch(request);
                if (cache && response.ok && response.type === 'basic') {
                    event.waitUntil(cache.put(request, response.clone()).catch(() => {}));
                }
                return response;
            };

            if (cached) {
                if (!isImmutableBuild) {
                    event.waitUntil(fetchAndCache().catch(() => {}));
                }
                return cached;
            }

            return fetchAndCache();
        })()
    );
});

