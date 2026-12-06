/* =====================================================
   AngResham — service worker (makes the site installable as an app)
   Deliberately careful: pages (cart, account, checkout, prices, stock)
   always come fresh from the server — nothing personal or price-related
   is ever stored. Only versioned CSS / JS / fonts / images are cached,
   and a small "you're offline" page is shown when there is no internet.
   ===================================================== */
'use strict';
const VERSION = 'ag-v2';
const SCOPE = self.registration.scope;              // e.g. https://shop.com/ or http://localhost/Angresham-main/
const OFFLINE_URL = SCOPE + 'offline.html';
const STATIC_CACHE = VERSION + '-static';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((c) => c.addAll([OFFLINE_URL, SCOPE + 'assets/images/icon-192.png']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

const isStatic = (url) =>
    url.origin === self.location.origin &&
    url.pathname.indexOf('/assets/') !== -1 &&
    !/\.php$/i.test(url.pathname) &&
    /\.(css|js|woff2?|png|jpe?g|webp|avif|svg|gif|ico)$/i.test(url.pathname);

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;                  // never touch form posts, cart/checkout actions
    const url = new URL(req.url);

    // Pages: always the network (fresh prices, stock, cart). Offline → friendly page.
    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Our own static files: serve from cache, refresh in the background (stale-while-revalidate).
    if (isStatic(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then((cache) =>
                cache.match(req).then((hit) => {
                    const fresh = fetch(req).then((res) => {
                        if (res && res.ok && res.type === 'basic') cache.put(req, res.clone());
                        return res;
                    }).catch(() => hit);
                    return hit || fresh;
                })
            )
        );
    }
    // Everything else (AJAX, admin, uploads via PHP, other sites) goes straight to the network.
});
