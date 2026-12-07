// Peta rute sales (Leaflet). Data rute ada di <script id="routeData">; warna penanda dibaca dari token CSS.

import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const root = document.querySelector('[data-route-map]');
if (root) {
    const tracks = JSON.parse(document.getElementById('routeData').textContent);
    const css = getComputedStyle(document.documentElement);
    const color = (name) => css.getPropertyValue(`--color-${name}`).trim();
    const C = { sky: color('sky-action'), ink: color('ink'), green: color('hadir-green'), red: color('belum-red'), amber: color('telat-amber'), faint: color('slate-faint') };

    const map = L.map('routeMap', { zoomControl: true, attributionControl: true }).setView([-2.5, 118], 5);
    const street = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);

    const layers = new Map(); // id -> { group, line, bounds, status }
    let selectedId = null;

    // Garis terpilih putih di atas satelit, gelap di atas peta jalan.
    function paint() {
        layers.forEach((l, id) => {
            const base = l.status === 'DISCONNECTED' ? C.red : C.sky;
            if (selectedId === null) l.line.setStyle({ weight: 3, opacity: onSatellite ? 0.9 : 0.55, color: base });
            else if (id === selectedId) l.line.setStyle({ weight: 5, opacity: 0.95, color: onSatellite ? '#fff' : C.ink });
            else l.line.setStyle({ weight: 3, opacity: onSatellite ? 0.5 : 0.3, color: base });
        });
    }

    // Citra satelit Esri tanpa API key. Jika tile ditolak, peta kembali ke peta jalan.
    let onSatellite = true;
    const esri = (service, options) => L.tileLayer(`https://server.arcgisonline.com/ArcGIS/rest/services/${service}/MapServer/tile/{z}/{y}/{x}`, { maxZoom: 19, ...options });
    const imagery = esri('World_Imagery', { attribution: 'Powered by <a href="https://www.esri.com" target="_blank" rel="noopener">Esri</a> · Source: Esri, Vantor, Earthstar Geographics, and the GIS User Community' });
    const satellite = L.layerGroup([imagery, esri('Reference/World_Transportation'), esri('Reference/World_Boundaries_and_Places')]);
    const control = L.control.layers({ Satelit: satellite, Peta: street }, null, { collapsed: false }).addTo(map);
    map.on('baselayerchange', (e) => {
        onSatellite = e.layer === satellite;
        paint();
    });
    imagery.once('tileerror', () => {
        map.removeLayer(satellite);
        control.remove();
        street.addTo(map);
        onSatellite = false;
        paint();
        map.attributionControl.addAttribution('Satelit tidak bisa dimuat');
    });
    map.removeLayer(street);
    satellite.addTo(map);

    const dot = (fill, size = 12) =>
        L.divIcon({
            className: '',
            iconSize: [size, size],
            iconAnchor: [size / 2, size / 2],
            html: `<span style="display:block;width:${size}px;height:${size}px;border-radius:50%;background:${fill};border:2px solid #fff;box-shadow:0 0 0 1px ${C.ink}33"></span>`,
        });

    const el = (tag, text, cls) => {
        const node = document.createElement(tag);
        node.textContent = text;
        if (cls) node.className = cls;
        return node;
    };

    function popup(t, p, label) {
        const box = document.createElement('div');
        box.append(el('strong', t.nama), el('div', `${label}${p.time ? ` · ${p.time}` : ''}`), el('div', `${p.lat.toFixed(6)}, ${p.lng.toFixed(6)}`));
        if (p.note) box.append(el('div', p.note));
        return box;
    }

    const all = L.featureGroup().addTo(map);
    const MARKS = { CLOCK_IN: [C.green, 'Clock-in'], CLOCK_OUT: [C.ink, 'Clock-out'], DISCONNECTED: [C.red, 'GPS terputus'], RECONNECTED: [C.amber, 'GPS tersambung kembali'] };

    tracks.forEach((t) => {
        const pts = t.waypoints.filter((p) => p.lat || p.lng);
        if (pts.length === 0) return;
        const group = L.featureGroup();
        const line = L.polyline(pts.map((p) => [p.lat, p.lng])).addTo(group);
        pts.forEach((p) => {
            const mark = MARKS[p.type];
            if (mark) L.marker([p.lat, p.lng], { icon: dot(mark[0]), title: `${t.nama}: ${mark[1]}` }).bindPopup(popup(t, p, mark[1])).addTo(group);
        });
        const lastP = pts[pts.length - 1];
        if (t.status !== 'COMPLETED') L.marker([lastP.lat, lastP.lng], { icon: dot(C.sky, 14), zIndexOffset: 500, title: `${t.nama}: posisi terakhir` }).bindPopup(popup(t, lastP, 'Posisi terakhir')).addTo(group);
        group.addTo(all);
        layers.set(t.id, { group, line, status: t.status, bounds: line.getBounds().isValid() ? line.getBounds() : L.latLngBounds([[lastP.lat, lastP.lng]]) });
    });

    const fitAll = () => (all.getLayers().length ? map.fitBounds(all.getBounds(), { padding: [30, 30], maxZoom: 16 }) : null);
    fitAll();
    paint();

    const detail = root.querySelector('[data-route-detail]');
    const picks = [...root.querySelectorAll('[data-route-pick]')];

    function showDetail(t) {
        const stat = { CONNECTED: 'Aktif, GPS tersambung', DISCONNECTED: 'GPS terputus', COMPLETED: 'Selesai, sudah clock-out' }[t.status] ?? t.status;
        const cut = t.waypoints.filter((p) => p.type === 'DISCONNECTED').length;
        const back = t.waypoints.filter((p) => p.type === 'RECONNECTED').length;
        const rows = [
            ['Sales', `${t.nama} (${t.username})`], ['Stasiun', t.stasiun || '-'], ['PIC', t.pic],
            ['Status', stat], ['Masuk', `${t.jam_in ?? '--:--'}${t.status_in === 'Late' ? ' (terlambat)' : ''}`], ['Pulang', t.jam_out ?? '--:--'],
            ['Jarak rute', `${t.km.toFixed(2).replace('.', ',')} km`], ['Titik rute', `${t.titik}${t.detail ? '' : ' (hanya titik clock-in/out)'}`],
            ['Putus / tersambung', `${cut} / ${back}`], ['Sinkron terakhir', t.last_sync ?? '-'],
            ['Realisasi', `WO ${t.wo ?? '-'} · HC ${t.hc ?? '-'} · target visit ${t.target_visit ?? '-'}`],
        ];
        const dl = document.createElement('dl');
        dl.className = 'grid grid-cols-2 gap-x-4 gap-y-1.5 sm:grid-cols-3';
        rows.forEach(([k, v]) => {
            const row = document.createElement('div');
            row.append(el('dt', k, 'ui-stat-label'), el('dd', v, 'text-[11.5px] font-semibold tabular-nums text-ink'));
            dl.append(row);
        });
        detail.replaceChildren(dl);
    }

    function select(id) {
        picks.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.routePick === id)));
        selectedId = id;
        paint();
        const t = tracks.find((x) => x.id === id);
        if (t) showDetail(t);
        const l = layers.get(id);
        if (l) {
            map.fitBounds(l.bounds, { padding: [40, 40], maxZoom: 17 });
            l.line.bringToFront();
        }
    }

    picks.forEach((b) => b.addEventListener('click', () => select(b.dataset.routePick)));
    root.querySelector('[data-route-all]').addEventListener('click', () => {
        picks.forEach((b) => b.setAttribute('aria-pressed', 'false'));
        selectedId = null;
        paint();
        detail.replaceChildren(el('p', 'Pilih sales di daftar untuk melihat detail rutenya.', 'text-slate-muted'));
        fitAll();
    });
    root.querySelector('[data-route-search]').addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        root.querySelectorAll('[data-route-item]').forEach((li) => li.classList.toggle('hidden', q !== '' && !li.dataset.search.includes(q)));
    });
}
