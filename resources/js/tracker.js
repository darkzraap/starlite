// Pelacak rute GPS sales selama jam kerja (setelah clock-in sampai clock-out).
// Titik dikirim ke server tiap ada pergerakan dan tiap 45 detik; bila GPS putus, clock-out dikunci sampai disambung ulang.

import { zonedTime } from './time.js';

const root = document.querySelector('[data-gps-tracker]');
if (root) {
    const { url, absen } = root.dataset;
    const tz = document.querySelector('[data-live-clock]')?.dataset.tz || 'Asia/Jakarta';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const STORE = `starlite.gps.${absen}`;
    const MIN_MOVE_M = 15;
    const HEARTBEAT_MS = 45000;
    const SILENCE_MS = 240000;

    const ui = {
        dot: root.querySelector('[data-gps-dot]'),
        title: root.querySelector('[data-gps-title]'),
        sub: root.querySelector('[data-gps-sub]'),
        km: root.querySelector('[data-gps-km]'),
        count: root.querySelector('[data-gps-count]'),
        reconnect: root.querySelector('[data-gps-reconnect]'),
        notice: root.querySelector('[data-gps-notice]'),
    };

    // Jarak dan jumlah titik mengikuti server (diperbarui tiap sinkron); antrean yang belum terkirim ditambahkan di layar.
    const srv = { km: Number(root.dataset.km || 0), count: Number(root.dataset.count || 0) };
    let points = []; // titik yang tercatat di perangkat ini
    let queue = []; // titik yang belum terkirim
    let disconnected = false;
    let statusDirty = false;
    let lastRecorded = null;
    let lastKnown = null;
    let lastTs = 0;
    let syncing = false;
    let closed = false;
    let watchId = null;
    let heartbeat = null;

    try {
        const saved = JSON.parse(localStorage.getItem(STORE) || 'null');
        if (saved) ({ points = [], queue = [] } = saved);
    } catch {
        points = [];
        queue = [];
    }
    const last = points[points.length - 1];
    if (last) lastRecorded = lastKnown = { lat: last.lat, lng: last.lng };

    const persist = () => {
        try {
            localStorage.setItem(STORE, JSON.stringify({ points: points.slice(-500), queue }));
        } catch {
            /* penyimpanan penuh: abaikan */
        }
    };

    function meters(a, b) {
        const rad = (d) => (d * Math.PI) / 180;
        const h = Math.sin(rad(b.lat - a.lat) / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(rad(b.lng - a.lng) / 2) ** 2;
        return 6371000 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
    }

    function render() {
        document.body.dataset.gpsDisconnected = disconnected ? '1' : '';
        window.dispatchEvent(new CustomEvent('gps-state', { detail: { disconnected } }));

        ui.km.textContent = `${srv.km.toFixed(2).replace('.', ',')} km`;
        ui.count.textContent = `${srv.count + queue.length} titik`;
        ui.dot.classList.toggle('bg-hadir-green', !disconnected);
        ui.dot.classList.toggle('bg-belum-red', disconnected);
        ui.title.textContent = disconnected ? 'GPS terputus' : 'GPS aktif dan tersambung';
        ui.title.classList.toggle('text-belum-red', disconnected);
        ui.title.classList.toggle('text-hadir-green', !disconnected);
        ui.sub.textContent = disconnected
            ? 'Pelacakan berhenti. Tombol clock-out dikunci.'
            : `Rute dicatat selama kamu bekerja. Pembaruan terakhir ${points.at(-1)?.time ?? zonedTime(tz)}.`;
        ui.reconnect.classList.toggle('hidden', !disconnected);
        ui.notice.classList.toggle('hidden', !disconnected);
    }

    function record(type, lat, lng, note = '', acc = 10) {
        const p = { type, lat: Number(lat), lng: Number(lng), time: zonedTime(tz), acc: Math.round(acc || 0), note };
        points.push(p);
        queue.push(p);
        lastRecorded = lastKnown = { lat: p.lat, lng: p.lng };
        persist();
        render();
        sync();
    }

    async function sync() {
        if (syncing || closed || (queue.length === 0 && !statusDirty)) return;
        syncing = true;
        const batch = queue.slice(0, 200);
        const status = disconnected ? 'DISCONNECTED' : 'CONNECTED';
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ absen, status, points: batch }),
            });
            if (res.status === 409) {
                // Rute sudah ditutup (sudah clock-out di perangkat lain) atau absensi tidak ditemukan.
                closed = true;
                stop();
                localStorage.removeItem(STORE);
                return;
            }
            if (res.ok) {
                const done = await res.json();
                srv.km = done.km;
                srv.count = done.titik;
                queue = queue.slice(batch.length);
                statusDirty = false;
                persist();
                render();
            }
        } catch {
            /* tidak ada sinyal: titik tetap di antrean dan dikirim pada percobaan berikutnya */
        } finally {
            syncing = false;
        }
        if (queue.length > 0 && !closed) setTimeout(sync, 2000);
    }

    function onPosition(pos) {
        lastTs = Date.now();
        const { latitude: lat, longitude: lng, accuracy } = pos.coords;
        lastKnown = { lat, lng };

        if (disconnected) {
            disconnected = false;
            record('RECONNECTED', lat, lng, 'GPS tersambung kembali otomatis', accuracy);
            return;
        }
        if (!lastRecorded || meters(lastRecorded, { lat, lng }) >= MIN_MOVE_M) {
            record('TRACK', lat, lng, 'Pergerakan sales', accuracy);
        } else {
            render();
        }
    }

    function onError(err) {
        if (disconnected) return;
        disconnected = true;
        statusDirty = true;
        const reason = err?.message || 'Sinyal GPS hilang atau izin dinonaktifkan';
        if (lastKnown) record('DISCONNECTED', lastKnown.lat, lastKnown.lng, `GPS terputus: ${reason}`);
        else {
            render();
            sync();
        }
    }

    function watch() {
        if (!navigator.geolocation) return onError({ message: 'Browser tidak mendukung GPS' });
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = navigator.geolocation.watchPosition(onPosition, onError, { enableHighAccuracy: true, maximumAge: 10000, timeout: 20000 });
    }

    function stop() {
        if (watchId !== null) navigator.geolocation?.clearWatch(watchId);
        watchId = null;
        clearInterval(heartbeat);
        document.body.dataset.gpsDisconnected = '';
        window.dispatchEvent(new CustomEvent('gps-state', { detail: { disconnected: false } }));
        root.classList.add('hidden');
    }

    ui.reconnect.addEventListener('click', () => {
        const label = ui.reconnect.textContent;
        ui.reconnect.disabled = true;
        ui.reconnect.textContent = 'Menghubungkan GPS...';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                ui.reconnect.disabled = false;
                ui.reconnect.textContent = label;
                disconnected = false;
                lastTs = Date.now();
                record('RECONNECTED', pos.coords.latitude, pos.coords.longitude, 'Disambung ulang lewat tombol', pos.coords.accuracy);
                watch();
            },
            (err) => {
                ui.reconnect.disabled = false;
                ui.reconnect.textContent = label;
                ui.notice.textContent = `Belum bisa membaca lokasi (${err.message || 'timeout'}). Pastikan GPS HP aktif dan izin lokasi diberikan, lalu coba lagi.`;
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    });

    heartbeat = setInterval(() => {
        if (closed) return;
        if (lastTs > 0 && Date.now() - lastTs > SILENCE_MS && !disconnected) onError({ message: 'Tidak ada sinyal GPS lebih dari 4 menit' });
        if (!disconnected) navigator.geolocation?.getCurrentPosition(onPosition, () => {}, { enableHighAccuracy: true, timeout: 10000, maximumAge: 15000 });
        sync();
    }, HEARTBEAT_MS);

    // Kembali ke tab ini: segarkan posisi supaya tidak dianggap putus.
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !disconnected) navigator.geolocation?.getCurrentPosition(onPosition, () => {}, { enableHighAccuracy: true, timeout: 10000, maximumAge: 10000 });
    });
    navigator.wakeLock?.request('screen').catch(() => {});

    render();
    watch();
    sync();
}
