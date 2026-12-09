// Service worker STARLITE: hanya agar aplikasi bisa dipasang (PWA) dan menampilkan halaman offline.
// Halaman dan data tidak disimpan di cache, supaya jam, lokasi, dan absensi selalu diambil langsung dari server.
const CACHE = 'starlite-offline-v2';
const OFFLINE = '/offline.html';
const ASSETS = [OFFLINE, '/icons/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

// Hanya pindah halaman (GET) yang ditangani: kalau jaringan putus, tampilkan halaman offline.
// Kirim form, foto, dan permintaan lain dibiarkan langsung ke jaringan.
self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    // Isi halaman offline (ikon) diambil dari cache, karena saat offline jaringan tidak bisa dipakai.
    if (ASSETS.includes(new URL(request.url).pathname)) {
        event.respondWith(fetch(request).catch(() => caches.match(request)));
        return;
    }
    if (request.mode !== 'navigate') return;
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
});
