
'use strict';

const CACHE_NAME = 'solarflow-static-v2';

const STATIC_ASSETS = [
    './manifest.json',
    './assets/css/style.css',
    './assets/js/app.js',
    './assets/images/icon-192.png',
    './assets/images/icon-512.png'
];

// Install new cache
self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(function (cache) {
                return cache.addAll(STATIC_ASSETS);
            })
            .then(function () {
                return self.skipWaiting();
            })
    );
});

// Activate new version and remove old SolarFlow caches
self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys()
            .then(function (keys) {
                return Promise.all(
                    keys
                        .filter(function (key) {
                            return key.startsWith('solarflow-') &&
                                   key !== CACHE_NAME;
                        })
                        .map(function (key) {
                            return caches.delete(key);
                        })
                );
            })
            .then(function () {
                return self.clients.claim();
            })
    );
});

/*
 * Cache only approved static assets.
 * Never cache PHP pages, API responses, login pages,
 * authenticated pages or company records.
 */
self.addEventListener('fetch', function (event) {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const assetUrls = STATIC_ASSETS.map(function (asset) {
        return new URL(asset, self.registration.scope).href;
    });

    if (!assetUrls.includes(request.url)) {
        return;
    }

    event.respondWith(
        caches.match(request).then(function (cached) {
            return cached || fetch(request);
        })
    );
});
