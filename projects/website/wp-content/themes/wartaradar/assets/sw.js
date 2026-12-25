/**
 * WartaRadar Service Worker — PWA Offline Cache
 * Free & Open Source
 */

const CACHE_NAME = 'wartaradar-v5';
const STATIC_ASSETS = [
    '/',
    '/wp-content/themes/wartaradar/style.css',
    '/wp-content/themes/wartaradar/assets/fonts/plus-jakarta-sans-latin.woff2',
    '/wp-content/themes/wartaradar/assets/front-page-utils.css',
    '/wp-content/themes/wartaradar/assets/hero-slider.css',
    '/wp-content/themes/wartaradar/assets/media-carousel.js',
];

// Install: cache critical static assets (best effort, satu gagal tidak membatalkan semua)
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            console.log('[SW] Caching critical assets');
            return Promise.all(
                STATIC_ASSETS.map((asset) =>
                    cache.add(asset).catch(() => console.log('[SW] Skip asset:', asset))
                )
            );
        }).catch(() => console.log('[SW] Some assets failed to cache'))
    );
    self.skipWaiting();
});

// Activate: clean old caches
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames
                    .filter((name) => name !== CACHE_NAME)
                    .map((name) => caches.delete(name))
            );
        })
    );
    self.clients.claim();
});

// Fetch: network-first untuk halaman (HTML), cache-first untuk aset statis
self.addEventListener('fetch', (event) => {
    // Skip non-GET requests
    if (event.request.method !== 'GET') return;

    // Skip chrome extensions, about:blank etc
    if (!event.request.url.startsWith('http')) return;

    const request = event.request;

    // Hanya tangani origin sendiri untuk dokumen; aset CDN tetap lewat jaringan browser
    const isSameOrigin = new URL(request.url).origin === self.location.origin;

    const isDocument =
        request.mode === 'navigate' ||
        request.destination === 'document' ||
        (request.headers.get('accept') || '').includes('text/html');

    /*
     * HTML tidak boleh cache-first.
     * Halaman harus selalu segar agar anchor (#podcast), menu, dan konten baru
     * langsung terlihat. Cache hanya dipakai sebagai cadangan saat offline.
     */
    if (isDocument && isSameOrigin) {
        event.respondWith(
            fetch(request)
                .then((networkResponse) => {
                    if (networkResponse && networkResponse.status === 200) {
                        const responseClone = networkResponse.clone();
                        caches.open(CACHE_NAME).then((cache) => {
                            cache.put(request, responseClone);
                        });
                    }
                    return networkResponse;
                })
                .catch(() =>
                    caches.match(request).then((cached) => cached || caches.match('/'))
                )
        );
        return;
    }

    // Aset statis: cache-first, lalu perbarui di belakang layar
    event.respondWith(
        caches.match(request).then((cached) => {
            const fetchPromise = fetch(request)
                .then((networkResponse) => {
                    if (networkResponse && networkResponse.status === 200 && isSameOrigin) {
                        const responseClone = networkResponse.clone();
                        caches.open(CACHE_NAME).then((cache) => {
                            cache.put(request, responseClone);
                        });
                    }
                    return networkResponse;
                })
                .catch(() => cached);

            return cached || fetchPromise;
        })
    );
});

// Background sync for form submissions
self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-newsletter') {
        event.waitUntil(syncNewsletterData());
    }
});

async function syncNewsletterData() {
    // Placeholder for newsletter subscription sync
    console.log('[SW] Syncing newsletter data...');
}

// Push notifications
self.addEventListener('push', (event) => {
    const options = {
        body: event.data ? event.data.text() : 'Breaking news dari WartaRadar!',
        icon: '/wp-content/themes/wartaradar/assets/icons/icon-192.png',
        badge: '/wp-content/themes/wartaradar/assets/icons/icon-72.png',
        vibrate: [100, 50, 100],
        data: { dateOfArrival: Date.now() },
        actions: [
            { action: 'open', title: 'Buka Berita' },
            { action: 'close', title: 'Tutup' }
        ]
    };
    
    event.waitUntil(
        self.registration.showNotification('WartaRadar - Breaking News', options)
    );
});

// Notification click handler
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    
    if (event.action === 'open') {
        event.waitUntil(
            clients.openWindow(self.location.origin)
        );
    }
});

console.log('[WartaRadar SW] Service Worker registered successfully');
