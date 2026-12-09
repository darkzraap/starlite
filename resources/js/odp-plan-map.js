// Peta plan vs aktual ODP (Attendance Harian > Lihat Maps). Data titik ada di <script id="odpPlanData">.
// Filter per sales dan per kategori berjalan di browser; peta menyesuaikan ke titik yang tampil.
// Rumah yang dicatat sales tampil sebagai titik kecil bertepi gelap di posisi GPS saat dicatat,
// dengan garis dari ODP-nya ke rumah itu (warna garis = hasil rumah).

import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { color } from './odp-pie.js';

const root = document.querySelector('[data-odp-plan-map]');
const data = document.getElementById('odpPlanData');

if (root && data) {
    const { points, houses = [], sales } = JSON.parse(data.textContent);
    const byId = new Map(sales.map((s) => [s.id, s]));
    const FILL = { visited: color('hadir-green'), extra: color('telat-amber'), missed: color('belum-red'), removed: color('slate-faint') };
    const ink = color('ink');
    const HOUSE = { HC: color('hadir-green'), WO: color('sky-action'), Ditolak: color('belum-red') };

    const map = L.map('odpPlanMap', { zoomControl: true }).setView([-2.5, 118], 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);
    const renderer = L.canvas({ padding: 0.3, tolerance: 6 });
    const layer = L.featureGroup().addTo(map);
    const evidenceLayer = L.layerGroup().addTo(map);

    const boxes = [...root.querySelectorAll('[data-plan-category]')];
    const houseBox = root.querySelector('[data-plan-houses]');
    const picks = [...root.querySelectorAll('[data-plan-pick]')];
    const allBtn = root.querySelector('[data-plan-all]');
    const detail = root.querySelector('[data-plan-detail]');
    let current = Number(root.dataset.selected) || null;

    const el = (tag, text, cls) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (cls) node.className = cls;
        return node;
    };
    const mapsLink = (lat, lng, text) => {
        const a = el('a', text, 'font-semibold text-sky-action-deep hover:text-sky-action');
        Object.assign(a, { href: `https://www.google.com/maps?q=${lat},${lng}`, target: '_blank', rel: 'noopener' });
        return a;
    };

    function popup(p) {
        const wrap = el('div', undefined, 'min-w-[190px] space-y-0.5 text-[11.5px] text-slate-body');
        wrap.append(el('div', p.kode, 'font-mono text-[12px] font-bold text-ink'));
        wrap.append(el('div', `${p.nama} · ${p.jenis}`, 'font-semibold text-ink'));
        const status = el('div', p.status, 'font-semibold');
        status.style.color = FILL[p.cat] === FILL.removed ? '' : FILL[p.cat];
        wrap.append(status);
        if (p.stasiun) wrap.append(el('div', p.stasiun, 'text-slate-muted'));
        if (p.evidence) wrap.append(el('div', `Evidence ${p.evidence} · ${p.jarak} m dari ODP`, 'text-slate-muted'));
        if (p.manual) wrap.append(el('div', 'Dicatat Admin lewat absen manual', 'text-slate-muted'));
        const links = el('div', undefined, 'flex flex-wrap gap-x-3 pt-1');
        links.append(mapsLink(p.lat, p.lng, 'Lokasi ODP'));
        if (p.ev_lat !== null) links.append(mapsLink(p.ev_lat, p.ev_lng, 'Lokasi evidence'));
        if (p.foto) {
            const a = el('a', 'Foto evidence', 'font-semibold text-sky-action-deep hover:text-sky-action');
            Object.assign(a, { href: p.foto, target: '_blank', rel: 'noopener' });
            links.append(a);
        }
        wrap.append(links);
        return wrap;
    }

    const houseLabel = (h) => `Rumah ${h.no} · Sales: ${h.nama}`;
    function housePopup(h) {
        const wrap = el('div', undefined, 'min-w-[200px] space-y-0.5 text-[11.5px] text-slate-body');
        const title = el('div', `Rumah ${h.no} · `, 'font-semibold text-ink');
        title.append(el('span', h.kode, 'font-mono'));
        wrap.append(title, el('div', `Sales: ${h.nama}`, 'font-semibold text-ink'));
        const result = el('div', h.tolak ? `${h.hasil} · ${h.tolak}` : h.hasil, 'font-semibold');
        result.style.color = HOUSE[h.hasil];
        wrap.append(result);
        if (h.detail) wrap.append(el('div', h.detail));
        if (h.catatan) wrap.append(el('div', `Catatan: ${h.catatan}`, 'text-slate-muted'));
        const meta = [`Dicatat ${h.jam}`];
        if (h.jarak !== null) meta.push(`${h.jarak} m dari ODP`);
        if (h.akurasi !== null) meta.push(`akurasi ±${h.akurasi} m`);
        wrap.append(el('div', meta.join(' · '), 'text-slate-muted'));
        const links = el('div', undefined, 'pt-1');
        links.append(mapsLink(h.lat, h.lng, 'Buka di Google Maps'));
        wrap.append(links);
        return wrap;
    }
    const houseMarkers = houses.map((h) => ({
        h,
        marker: L.circleMarker([h.lat, h.lng], {
            renderer, radius: 5, weight: 2, color: ink, fillColor: HOUSE[h.hasil] || ink, fillOpacity: 1, bubblingMouseEvents: false,
        })
            .bindTooltip(houseLabel(h), { direction: 'top', offset: [0, -6] })
            .bindPopup(() => housePopup(h)),
        line: h.odp_lat === null || h.odp_lng === null ? null : L.polyline([[h.odp_lat, h.odp_lng], [h.lat, h.lng]], {
            renderer, color: HOUSE[h.hasil] || ink, weight: 2, opacity: 0.8, interactive: false,
        }),
    }));

    // Titik yang dihapus sales digambar dulu, supaya tidak menutupi titik lain di posisi yang sama.
    const order = { removed: 0, missed: 1, extra: 2, visited: 3 };
    const markers = [...points].sort((a, b) => order[a.cat] - order[b.cat]).map((p) => ({
        p,
        marker: L.circleMarker([p.lat, p.lng], {
            renderer, radius: 7, weight: 2, color: '#fff', fillColor: FILL[p.cat], fillOpacity: 1, bubblingMouseEvents: false,
        })
            .bindTooltip(`${p.kode} · ${p.nama}`, { direction: 'top', offset: [0, -8] })
            .bindPopup(() => popup(p)),
    }));

    const checked = () => new Set(boxes.filter((b) => b.checked).map((b) => b.value));

    function render(fit = false) {
        const cats = checked();
        const counts = { visited: 0, extra: 0, missed: 0, removed: 0 };
        layer.clearLayers();
        evidenceLayer.clearLayers();
        const shownHouses = houseMarkers.filter(({ h }) => !current || h.sales === current);
        // Garis ODP ke rumah digambar paling awal, supaya berada di bawah semua titik.
        if (houseBox?.checked) shownHouses.forEach(({ line }) => line?.addTo(evidenceLayer));

        markers.forEach(({ p, marker }) => {
            if (current && p.sales !== current) return;
            counts[p.cat]++;
            if (!cats.has(p.cat)) return;
            marker.addTo(layer);
            // Satu sales: tampilkan juga posisi saat evidence dikirim, dengan garis ke ODP-nya.
            if (current && p.ev_lat !== null) {
                L.polyline([[p.lat, p.lng], [p.ev_lat, p.ev_lng]], { renderer, color: ink, weight: 1.5, opacity: 0.6, dashArray: '4 4', interactive: false }).addTo(evidenceLayer);
                L.circleMarker([p.ev_lat, p.ev_lng], { renderer, radius: 3.5, weight: 1, color: '#fff', fillColor: ink, fillOpacity: 1, interactive: false }).addTo(evidenceLayer);
            }
        });
        // Rumah digambar setelah ODP supaya titik kecilnya tidak tertutup titik ODP.
        counts.house = shownHouses.length;
        if (houseBox?.checked) shownHouses.forEach(({ marker }) => marker.addTo(layer));
        root.querySelectorAll('[data-plan-count]').forEach((n) => (n.textContent = String(counts[n.dataset.planCount])));

        picks.forEach((b) => b.setAttribute('aria-pressed', String(Number(b.dataset.planPick) === current)));
        allBtn.setAttribute('aria-pressed', String(!current));
        allBtn.classList.toggle('ui-btn-primary', !current);
        renderDetail();

        if (fit && layer.getLayers().length) {
            map.fitBounds(layer.getBounds(), { padding: [30, 30], maxZoom: 17 });
        }
    }

    // Perbandingan teks untuk sales terpilih: ODP plan di kiri, ODP yang benar-benar dikunjungi di kanan.
    function renderDetail() {
        if (!current) {
            detail.replaceChildren(el('p', 'Pilih sales di daftar untuk melihat perbandingan plan dan aktualnya.', 'text-slate-muted'));
            return;
        }
        const s = byId.get(current);
        const mine = points.filter((p) => p.sales === current);
        const plan = mine.filter((p) => p.jenis === 'Plan');
        const actual = mine.filter((p) => p.cat === 'visited' || p.cat === 'extra');
        const myHouses = houseMarkers.filter(({ h }) => h.sales === current);

        const column = (title, list, empty) => {
            const box = el('div', undefined, 'min-w-0');
            box.append(el('p', title, 'ui-stat-label mb-1'));
            if (!list.length) {
                box.append(el('p', empty, 'text-slate-muted'));
                return box;
            }
            const ul = el('ul', undefined, 'space-y-0.5');
            list.forEach((p) => {
                const li = el('li', undefined, 'flex items-center gap-1.5');
                const dot = el('i', undefined, 'inline-block size-2 shrink-0 rounded-full');
                dot.style.background = FILL[p.cat];
                const code = el('button', p.kode, 'mono font-semibold text-ink hover:text-sky-action-deep');
                code.type = 'button';
                code.addEventListener('click', () => {
                    const hit = markers.find((m) => m.p === p);
                    if (!hit) return;
                    map.setView([p.lat, p.lng], Math.max(map.getZoom(), 17));
                    if (layer.hasLayer(hit.marker)) hit.marker.openPopup();
                });
                li.append(dot, code, el('span', p.status, 'truncate text-[10.5px] text-slate-muted'));
                ul.append(li);
            });
            box.append(ul);
            return box;
        };

        const head = el('p', undefined, 'mb-2 font-semibold text-ink');
        head.append(document.createTextNode(s.nama), el('span', ` · ${s.stasiun || '-'}`, 'font-normal text-slate-muted'));
        const houseColumn = () => {
            const box = el('div', undefined, 'col-span-2 min-w-0 sm:col-span-1');
            box.append(el('p', `Rumah (${myHouses.length})`, 'ui-stat-label mb-1'));
            if (!myHouses.length) {
                box.append(el('p', 'Belum ada rumah dengan lokasi.', 'text-slate-muted'));
                return box;
            }
            const ul = el('ul', undefined, 'space-y-0.5');
            myHouses.forEach(({ h, marker }) => {
                const li = el('li', undefined, 'flex items-center gap-1.5');
                const dot = el('i', undefined, 'inline-block size-2 shrink-0 rounded-full');
                dot.style.background = HOUSE[h.hasil];
                const name = el('button', `Rumah ${h.no}`, 'font-semibold text-ink hover:text-sky-action-deep');
                name.type = 'button';
                name.addEventListener('click', () => {
                    map.setView([h.lat, h.lng], Math.max(map.getZoom(), 18));
                    if (layer.hasLayer(marker)) marker.openPopup();
                });
                li.append(dot, name, el('span', `${h.kode} · ${h.tolak || h.hasil}`, 'truncate text-[10.5px] text-slate-muted'));
                ul.append(li);
            });
            box.append(ul);
            return box;
        };
        const grid = el('div', undefined, 'grid grid-cols-2 gap-3 sm:grid-cols-3');
        grid.append(column(`Plan (${plan.length})`, plan, 'Tidak ada ODP plan.'), column(`Aktual (${actual.length})`, actual, 'Belum ada ODP yang dikunjungi.'), houseColumn());
        const parts = [head, grid];
        if (s.skip) parts.push(el('p', `Tidak berkunjung: ${s.skip}`, 'mt-2 font-semibold text-telat-amber'));
        if (s.unlocated) parts.push(el('p', `${s.unlocated} ODP tanpa koordinat tidak tampil di peta.`, 'mt-1 text-telat-amber'));
        detail.replaceChildren(...parts);
    }

    picks.forEach((btn) => btn.addEventListener('click', () => {
        const id = Number(btn.dataset.planPick);
        current = current === id ? null : id;
        render(true);
    }));
    allBtn.addEventListener('click', () => {
        current = null;
        render(true);
    });
    boxes.forEach((b) => b.addEventListener('change', () => render(false)));
    houseBox?.addEventListener('change', () => render(false));

    root.querySelector('[data-plan-search]')?.addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        let shown = 0;
        root.querySelectorAll('[data-plan-item]').forEach((li) => {
            li.hidden = q !== '' && !li.dataset.search.includes(q);
            if (!li.hidden) shown++;
        });
        root.querySelector('[data-plan-empty]').hidden = shown > 0;
    });

    render(true);
    new ResizeObserver(() => map.invalidateSize()).observe(document.getElementById('odpPlanMap'));
}
