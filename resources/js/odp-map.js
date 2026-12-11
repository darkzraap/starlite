// Peta ODP (Leaflet). Data titik ada di <script id="odpMapData">.
// Tiap titik berupa lingkaran yang dibagi seperti diagram pie sesuai jumlah port per status.
// Titik yang berdekatan digabung jadi cluster (lihat odp-cluster.js), supaya ribuan ODP tetap ringan.

import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { clusterLayer } from './odp-cluster.js';
import { color, STATUS } from './odp-pie.js';

const box = document.getElementById('odpMap');
const data = document.getElementById('odpMapData');

if (box && data) {
    const points = JSON.parse(data.textContent);
    // Status port yang dicentang: pie hanya menggambar port berstatus ini, popup tetap menampilkan semua.
    const checked = JSON.parse(data.dataset.statuses || 'null');
    // Di HP zoom cukup dengan cubit; tombol zoom hanya di layar lebar, di kanan bawah supaya tidak tertutup panel filter.
    const wide = window.matchMedia('(min-width: 768px)').matches;
    const map = L.map(box, { zoomControl: false, attributionControl: true }).setView([-2.5, 118], 5);
    if (wide) L.control.zoom({ position: 'bottomright' }).addTo(map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);

    // Di HP panel filter menutupi hampir separuh layar, jadi disembunyikan selama popup terbuka supaya isinya terbaca utuh.
    const filter = document.querySelector('[data-map-filter]');
    if (!wide) {
        map.on('popupopen', () => filter?.classList.add('hidden'));
        map.on('popupclose', () => filter?.classList.remove('hidden'));
    }

    // Semua titik digambar di satu kanvas. Klik tetap bekerja: Leaflet mencocokkan posisi klik dengan lingkaran titik.
    const renderer = L.canvas({ padding: 0.3, tolerance: 6 });

    const el = (tag, text, cls) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (cls) node.className = cls;
        return node;
    };

    function link(href, text) {
        const a = el('a', text, 'font-semibold text-sky-action-deep hover:text-sky-action');
        a.href = href;
        return a;
    }

    function coordinates(lat, lng) {
        const dl = el('dl', undefined, 'mt-1.5 grid grid-cols-[auto_1fr] gap-x-2');
        [['Latitude', lat], ['Longitude', lng]].forEach(([name, value]) => {
            dl.append(el('dt', name, 'text-slate-muted'), el('dd', String(value), 'mono select-all font-semibold text-ink'));
        });
        return dl;
    }

    function popup(p) {
        const wrap = el('div', undefined, 'min-w-[210px] text-[11.5px] text-slate-body');
        wrap.append(el('div', p.kode, 'font-mono text-[12px] font-bold text-ink'));
        wrap.append(el('div', `ODC ${p.odc} · ${p.stasiun}`, 'text-slate-muted'));
        if (p.lokasi) wrap.append(el('div', p.lokasi, 'text-slate-muted'));

        wrap.append(coordinates(p.lat, p.lng));

        // Satu baris per port, selalu 8 baris. Titik-titik penghubung memudahkan mata mengikuti nomor ke statusnya.
        const list = el('ol', undefined, 'mt-1.5 border-t border-slate-divider pt-1');
        const count = Math.max(8, ...Object.keys(p.daftar).map(Number));
        for (let port = 1; port <= count; port++) {
            const [name, fill] = STATUS[p.daftar[port]] ?? [];
            const row = el('li', undefined, 'flex items-center gap-2 leading-5');
            const dot = el('i', undefined, `size-2 shrink-0 rounded-full ${name ? '' : 'border border-slate-edge-strong'}`);
            if (name) dot.style.background = fill;
            row.append(
                el('span', `Port ${port}`, 'shrink-0 tabular-nums'),
                el('span', undefined, 'flex-1 border-t border-dashed border-slate-edge-strong'),
                dot,
                el('span', name ?? 'Belum ada data', `w-[84px] shrink-0 ${name ? 'font-semibold text-ink' : 'text-slate-faint'}`),
            );
            list.append(row);
        }
        wrap.append(list);

        if (p.maps) {
            const a = link(p.maps, 'Buka di Google Maps');
            a.classList.add('mt-1.5', 'inline-block');
            a.target = '_blank';
            a.rel = 'noopener';
            wrap.append(a);
        }
        return wrap;
    }

    // Sisakan ruang untuk panel filter di atas dan ringkasan di bawah.
    if (points.length) {
        map.fitBounds(L.latLngBounds(points.map((p) => [p.lat, p.lng])), { paddingTopLeft: [24, 230], paddingBottomRight: [24, 70], maxZoom: 16 });
    }

    const clusters = clusterLayer(map, points, {
        renderer,
        checked,
        popup,
        popupOptions: { autoPanPaddingTopLeft: [20, 230], autoPanPaddingBottomRight: [20, 70] },
    });

    setupSearch(points.map((p, index) => ({ p, index, key: p.kode.toUpperCase() })), clusters.reveal, el);

    // Lokasi pengguna saat ini. Warna tinta, bukan biru, karena biru di peta ini berarti Dismantle.
    const ink = color('ink');
    setupCoordinateSearch(map, ink, el, link, coordinates);
    const locateBtn = document.querySelector('[data-locate]');
    const locateMsg = document.querySelector('[data-locate-message]');
    let me = null;
    let centerOnNextFix = false;

    const meIcon = L.divIcon({
        className: '',
        iconSize: [16, 16],
        iconAnchor: [8, 8],
        html: `<span style="display:block;width:16px;height:16px;border-radius:50%;background:${ink};border:3px solid #fff"></span>`,
    });

    function say(text) {
        if (!locateMsg) return;
        locateMsg.textContent = text ?? '';
        locateMsg.hidden = !text;
    }

    function onFix(pos) {
        const at = [pos.coords.latitude, pos.coords.longitude];
        const accuracy = Math.round(pos.coords.accuracy);
        say(null);
        if (!me) {
            me = {
                circle: L.circle(at, { radius: accuracy, color: ink, weight: 1, opacity: 0.3, fillColor: ink, fillOpacity: 0.08, interactive: false }).addTo(map),
                marker: L.marker(at, { icon: meIcon, zIndexOffset: 1000, title: 'Lokasi saya', keyboard: false }).addTo(map),
            };
        }
        me.circle.setLatLng(at).setRadius(accuracy);
        me.marker.setLatLng(at).bindPopup(`Lokasi kamu saat ini · akurasi ±${accuracy} m`);
        if (centerOnNextFix) {
            centerOnNextFix = false;
            map.setView(at, Math.max(map.getZoom(), 16));
        }
    }

    function onFail(err) {
        centerOnNextFix = false;
        if (!window.isSecureContext) return say('Lokasi hanya bisa dibaca lewat alamat https.');
        say(err.code === err.PERMISSION_DENIED
            ? 'Izin lokasi ditolak. Izinkan lokasi untuk situs ini di pengaturan browser.'
            : 'GPS belum dapat sinyal. Pindah ke tempat terbuka lalu coba lagi.');
    }

    if ('geolocation' in navigator) {
        // Titik lokasi ikut bergerak selama halaman terbuka.
        navigator.geolocation.watchPosition(onFix, onFail, { enableHighAccuracy: true, maximumAge: 10000, timeout: 20000 });
        locateBtn?.addEventListener('click', () => {
            if (me) {
                map.setView(me.marker.getLatLng(), Math.max(map.getZoom(), 16));
                return;
            }
            centerOnNextFix = true;
            say(null);
            navigator.geolocation.getCurrentPosition(onFix, onFail, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
        });
    } else {
        locateBtn?.setAttribute('hidden', '');
    }

    // Ukuran peta berubah saat sidebar disembunyikan atau layar diputar.
    new ResizeObserver(() => map.invalidateSize()).observe(box);
}

/**
 * Cari kode ODP di titik yang sedang tampil. Urutan hasil: kode persis, awalan, lalu yang memuat isian.
 * Memilih hasil memusatkan peta ke titiknya dan membuka popup.
 */
function setupSearch(markers, reveal, el) {
    const root = document.querySelector('[data-odp-search]');
    if (!root) return;
    const input = root.querySelector('input');
    const list = root.querySelector('[role="listbox"]');
    const message = root.querySelector('[data-odp-search-message]');
    const LIMIT = 8;
    let results = [];
    let active = -1;

    const say = (text) => {
        message.textContent = text ?? '';
        message.hidden = !text;
    };

    function close() {
        list.hidden = true;
        list.replaceChildren();
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function search(term) {
        const q = term.trim().toUpperCase();
        if (!q) return [];
        const rank = (key) => (key === q ? 0 : key.startsWith(q) ? 1 : 2);
        return markers
            .filter((m) => m.key.includes(q))
            .sort((a, b) => rank(a.key) - rank(b.key) || a.key.localeCompare(b.key, undefined, { numeric: true }))
            .slice(0, LIMIT);
    }

    function render() {
        list.replaceChildren(...results.map((m, i) => {
            const li = el('li', undefined, `flex cursor-pointer items-baseline gap-2 px-2.5 py-1.5 text-[11.5px] max-md:py-2.5 ${i === active ? 'bg-sky-wash text-sky-action-deep' : 'hover:bg-page-ground'}`);
            li.id = `odpSearchOption${i}`;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', String(i === active));
            li.append(el('span', m.p.kode, 'mono font-semibold'), el('span', m.p.stasiun, 'min-w-0 truncate text-[10.5px] text-slate-muted'));
            // mousedown supaya input tidak kehilangan fokus sebelum hasil dipilih.
            li.addEventListener('mousedown', (e) => {
                e.preventDefault();
                pick(m);
            });
            return li;
        }));
        list.hidden = !results.length;
        input.setAttribute('aria-expanded', String(results.length > 0));
        if (active >= 0) input.setAttribute('aria-activedescendant', `odpSearchOption${active}`);
        else input.removeAttribute('aria-activedescendant');
    }

    function pick(m) {
        input.value = m.p.kode;
        close();
        say(null);
        input.blur();
        reveal(m.index);
    }

    input.addEventListener('input', () => {
        results = search(input.value);
        active = -1;
        say(input.value.trim() && !results.length
            ? 'Kode ini tidak ada di peta. Bisa jadi ODP-nya belum punya koordinat, atau tersaring stasiun dan status di atas.'
            : null);
        render();
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!results.length) return;
            e.preventDefault();
            const step = e.key === 'ArrowDown' ? 1 : -1;
            active = (active + step + results.length) % results.length;
            render();
        } else if (e.key === 'Enter') {
            // Enter di kotak ini memilih hasil, bukan mengirim form filter.
            e.preventDefault();
            if (results.length) pick(results[Math.max(active, 0)]);
        } else if (e.key === 'Escape') {
            close();
        }
    });

    input.addEventListener('blur', close);
    input.addEventListener('focus', () => {
        if (input.value.trim()) {
            results = search(input.value);
            render();
        }
    });
}

/**
 * Cari posisi bebas lewat latitude dan longitude, tidak harus titik ODP.
 * Menaruh satu penanda di posisi itu; pencarian berikutnya memindahkan penanda yang sama.
 * Koordinat dari Google Maps ("-6.9, 107.6") boleh ditempel sekaligus di kotak latitude.
 */
function setupCoordinateSearch(map, ink, el, link, coordinates) {
    const root = document.querySelector('[data-coordinate-search]');
    if (!root) return;
    const [latInput, lngInput] = root.querySelectorAll('input');
    const message = root.querySelector('[data-coordinate-message]');
    const clear = root.querySelector('[data-coordinate-clear]');
    let marker = null;

    const say = (text) => {
        message.textContent = text ?? '';
        message.hidden = !text;
    };

    // Menerima desimal dengan titik atau koma.
    const number = (text) => (/^-?\d+([.,]\d+)?$/.test(text.trim()) ? Number(text.trim().replace(',', '.')) : null);

    function splitPair() {
        const pair = latInput.value.trim().match(/^\(?\s*(-?\d+\.\d+)\s*[,;\s]\s*(-?\d+\.\d+)\s*\)?$/);
        if (pair) [, latInput.value, lngInput.value] = pair;
    }

    function popup(lat, lng) {
        const wrap = el('div', undefined, 'min-w-[200px] text-[11.5px] text-slate-body');
        wrap.append(el('div', 'Posisi yang dicari', 'text-[12px] font-bold text-ink'), coordinates(lat, lng));
        const a = link(`https://www.google.com/maps?q=${lat},${lng}`, 'Buka di Google Maps');
        a.classList.add('mt-1.5', 'inline-block');
        a.target = '_blank';
        a.rel = 'noopener';
        wrap.append(a);
        return wrap;
    }

    function search() {
        splitPair();
        const lat = number(latInput.value);
        const lng = number(lngInput.value);
        if (lat === null || lng === null) return say('Isi latitude dan longitude dengan angka, contoh -6.914744 dan 107.609810.');
        if (Math.abs(lat) > 90 || Math.abs(lng) > 180) return say('Latitude harus -90 sampai 90, longitude -180 sampai 180. Cek apakah keduanya tertukar.');
        say(null);
        document.activeElement?.blur();
        marker ??= L.marker([lat, lng], {
            icon: L.divIcon({
                className: '',
                iconSize: [26, 34],
                iconAnchor: [13, 33],
                popupAnchor: [0, -30],
                html: `<svg width="26" height="34" viewBox="0 0 26 34" aria-hidden="true"><path d="M13 33C13 33 25 20.6 25 13A12 12 0 0 0 1 13c0 7.6 12 20 12 20Z" fill="${ink}" stroke="#fff" stroke-width="2"/><circle cx="13" cy="13" r="4.5" fill="#fff"/></svg>`,
            }),
            title: 'Posisi yang dicari',
            zIndexOffset: 900,
        });
        marker.setLatLng([lat, lng]).addTo(map);
        marker.unbindPopup().bindPopup(popup(lat, lng), { autoPanPaddingTopLeft: [20, 230] });
        map.setView([lat, lng], Math.max(map.getZoom(), 17), { animate: false });
        marker.openPopup();
        clear.hidden = false;
    }

    root.querySelector('[data-coordinate-go]').addEventListener('click', search);
    clear.addEventListener('click', () => {
        marker?.remove();
        latInput.value = '';
        lngInput.value = '';
        clear.hidden = true;
        say(null);
    });
    latInput.addEventListener('paste', () => setTimeout(splitPair));
    [latInput, lngInput].forEach((input) =>
        input.addEventListener('keydown', (e) => {
            // Enter mencari posisi, bukan mengirim form filter.
            if (e.key !== 'Enter') return;
            e.preventDefault();
            search();
        }),
    );
}
