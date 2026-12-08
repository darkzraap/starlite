// Peta ODP (Leaflet). Data titik ada di <script id="odpMapData">.
// Tiap titik berupa lingkaran yang dibagi seperti diagram pie sesuai jumlah port per status.

import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { color, PieMarker, slices, STATUS } from './odp-pie.js';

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

    function popup(p) {
        const wrap = el('div', undefined, 'min-w-[180px] text-[11.5px] text-slate-body');
        wrap.append(el('div', p.kode, 'font-mono text-[12px] font-bold text-ink'));
        wrap.append(el('div', `ODC ${p.odc} · ${p.stasiun}`, 'text-slate-muted'));
        if (p.lokasi) wrap.append(el('div', p.lokasi, 'text-slate-muted'));

        const list = el('dl', undefined, 'mt-1.5 grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5');
        let total = 0;
        STATUS.forEach(([name, fill]) => {
            const n = p.ports[name] ?? 0;
            total += n;
            const dt = el('dt');
            const dot = el('i', undefined, 'mr-1 inline-block size-2 rounded-full align-[1px]');
            dot.style.background = fill;
            dt.append(dot, document.createTextNode(name));
            list.append(dt, el('dd', String(n), `text-right tabular-nums ${n ? 'font-semibold text-ink' : 'text-slate-faint'}`));
        });
        list.append(el('dt', 'Total port', 'font-semibold text-ink'), el('dd', String(total), 'text-right font-bold tabular-nums text-ink'));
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

    const group = L.featureGroup().addTo(map);
    const markers = points.map((p) => ({
        p,
        key: p.kode.toUpperCase(),
        marker: new PieMarker([p.lat, p.lng], { renderer, radius: 8, slices: slices(p.ports, checked), bubblingMouseEvents: false })
            .bindPopup(() => popup(p), { autoPanPaddingTopLeft: [20, 190], autoPanPaddingBottomRight: [20, 70] })
            .addTo(group),
    }));

    setupSearch(map, markers, el);

    // Sisakan ruang untuk panel filter di atas dan ringkasan di bawah.
    if (group.getLayers().length) {
        map.fitBounds(group.getBounds(), { paddingTopLeft: [24, 190], paddingBottomRight: [24, 70], maxZoom: 16 });
    }

    // Lokasi pengguna saat ini. Warna tinta, bukan biru, karena biru di peta ini berarti Dismantle.
    const ink = color('ink');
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
function setupSearch(map, markers, el) {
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
        map.closePopup();
        map.setView(m.marker.getLatLng(), Math.max(map.getZoom(), 18));
        m.marker.openPopup();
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
