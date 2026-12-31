const CACHE_PREFIX = 'uec-v2-static-';
const CACHE_NAME = `${CACHE_PREFIX}v1`;
const OFFLINE_URL = '/offline.html';
const PRECACHE_PATHS = [
    OFFLINE_URL,
    '/icons/uec-192.png',
    '/icons/uec-512.png',
    '/icons/uec-maskable-512.png',
    '/icons/apple-touch-icon.png',
];
const EXACT_STATIC_PATHS = new Set([
    OFFLINE_URL,
    '/icons/uec-192.png',
    '/icons/uec-512.png',
    '/icons/uec-maskable-512.png',
    '/icons/apple-touch-icon.png',
    '/images/uitm.logo.webp',
]);
const VERSIONED_VITE_ASSET = /^\/build\/assets\/(?:app|uec|esm|fonts|instrument-sans)-[A-Za-z0-9_-]{8,}\.(?:css|js|woff|woff2)$/;

function isApprovedStaticPath(pathname) {
    return EXACT_STATIC_PATHS.has(pathname) || VERSIONED_VITE_ASSET.test(pathname);
}

function hasApprovedContentType(pathname, response) {
    const contentType = (response.headers.get('content-type') || '').split(';')[0].trim().toLowerCase();

    if (pathname.endsWith('.css')) {
        return contentType === 'text/css';
    }

    if (pathname.endsWith('.js')) {
        return ['text/javascript', 'application/javascript'].includes(contentType);
    }

    if (pathname.endsWith('.woff') || pathname.endsWith('.woff2')) {
        return ['font/woff', 'font/woff2', 'application/font-woff'].includes(contentType);
    }

    if (pathname.endsWith('.webp')) {
        return contentType === 'image/webp';
    }

    if (pathname.endsWith('.png')) {
        return contentType === 'image/png';
    }

    return pathname === OFFLINE_URL && contentType === 'text/html';
}

function isSafeCacheResponse(pathname, response) {
    const cacheControl = (response.headers.get('cache-control') || '').toLowerCase();
    const cacheDirectives = cacheControl.split(',').map((directive) => directive.trim().split('=')[0]);
    const vary = (response.headers.get('vary') || '').trim();
    const varyHeaders = vary.split(',').map((header) => header.trim().toLowerCase());

    return response.type === 'basic'
        && response.status === 200
        && !response.redirected
        && !cacheDirectives.some((directive) => ['private', 'no-store'].includes(directive))
        && !varyHeaders.some((header) => ['*', 'cookie', 'authorization'].includes(header))
        && !response.headers.has('set-cookie')
        && hasApprovedContentType(pathname, response);
}

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_NAME);

        for (const pathname of PRECACHE_PATHS) {
            const request = new Request(new URL(pathname, self.location.origin), {
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const response = await fetch(request);

            if (!isSafeCacheResponse(pathname, response)) {
                throw new Error(`UEC static asset could not be cached: ${pathname}`);
            }

            await cache.put(request, response.clone());
        }

        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const cacheNames = await caches.keys();
        await Promise.all(cacheNames
            .filter((cacheName) => cacheName.startsWith(CACHE_PREFIX) && cacheName !== CACHE_NAME)
            .map((cacheName) => caches.delete(cacheName)));
        await self.clients.claim();
    })());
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

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(async () => {
            const cachedOfflinePage = await caches.open(CACHE_NAME).then((cache) => cache.match(OFFLINE_URL));

            return cachedOfflinePage || Response.error();
        }));
        return;
    }

    if (url.search !== '' || url.hash !== '' || request.headers.has('authorization') || !isApprovedStaticPath(url.pathname)) {
        return;
    }

    event.respondWith((async () => {
        const cache = await caches.open(CACHE_NAME);
        const cachedResponse = await cache.match(request);

        try {
            const response = await fetch(request);

            if (isSafeCacheResponse(url.pathname, response)) {
                await cache.put(request, response.clone());
            }

            return response;
        } catch (error) {
            if (cachedResponse) {
                return cachedResponse;
            }

            throw error;
        }
    })());
});
