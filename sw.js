/* ICNHAEM-2027 Lightweight PWA Service Worker (Offline Shell Only — Never Caches /api/ or POST) */
const CACHE_NAME = 'icnhaem-2027-v5.5';
const CORE_ASSETS = [
    '/',
    '/about',
    '/abstract',
    '/registration',
    '/faq',
    '/contact',
    '/portal',
    '/terms',
    '/manifest.json',
    '/assets/css/style.css?v=5.2',
    '/assets/css/living-ui.css?v=5.2',
    '/assets/js/main.js?v=5.2',
    '/assets/js/living-ui.js?v=5.2',
    '/assets/images/favicon.svg',
    '/assets/images/icon-192.png'
];

self.addEventListener('install', function (event) {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.addAll(CORE_ASSETS).catch(function () {});
        })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (k) { return k !== CACHE_NAME; })
                    .map(function (k) { return caches.delete(k); })
            );
        }).then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (event) {
    var req = event.request;
    if (req.method !== 'GET') return;
    var url = new URL(req.url);
    if (url.origin !== self.location.origin) return;
    if (url.pathname.indexOf('/api/') === 0 || url.pathname.indexOf('/uploads/') === 0) return;

    // Network-first for HTML navigations so fresh updates load immediately
    if (req.mode === 'navigate' || (req.headers.get('accept') || '').indexOf('text/html') !== -1) {
        event.respondWith(
            fetch(req).then(function (res) {
                if (res && res.ok) {
                    var copy = res.clone();
                    caches.open(CACHE_NAME).then(function (cache) { cache.put(req, copy); });
                }
                return res;
            }).catch(function () {
                return caches.match(req).then(function (cached) {
                    return cached || caches.match('/');
                });
            })
        );
        return;
    }

    // Stale-while-revalidate for static assets (CSS, JS, images)
    event.respondWith(
        caches.match(req).then(function (cached) {
            var networkFetch = fetch(req).then(function (res) {
                if (res && res.ok && res.type === 'basic') {
                    var copy = res.clone();
                    caches.open(CACHE_NAME).then(function (cache) { cache.put(req, copy); });
                }
                return res;
            }).catch(function () { return cached; });
            return cached || networkFetch;
        })
    );
});
