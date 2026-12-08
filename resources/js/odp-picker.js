// Peta pilihan ODP di halaman Absen sales: form clock-in dan pop up Tambah ODP.
// Titik dimuat dari server sesuai stasiun; ketuk titik untuk memilih atau membatalkan.
// Warna titik dan filter status sama dengan ODP Maps.
// ODP yang sudah dipilih sales lain hari ini digambar pudar dan tidak bisa dipilih.

import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { color, matchesStatuses, PieMarker, portTotals, slices, STATUS } from './odp-pie.js';

const el = (tag, text, cls) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (cls) node.className = cls;
    return node;
};

document.querySelectorAll('[data-odp-picker]').forEach(setupPicker);

function setupPicker(root) {
    const form = root.closest('form');
    const box = root.querySelector('[data-odp-pick-map]');
    const status = root.querySelector('[data-odp-status]');
    const count = root.querySelector('[data-odp-count]');
    const chips = root.querySelector('[data-odp-selected]');
    const inputs = root.querySelector('[data-odp-inputs]');
    const find = root.querySelector('[data-odp-find]');
    const findList = root.querySelector('[data-odp-find-list]');
    const stationsFrom = root.dataset.stationsFrom;
    const exclude = new Set(JSON.parse(root.dataset.exclude || '[]').map((k) => k.toUpperCase()));
    const selected = new Set(JSON.parse(root.dataset.selected || '[]'));
    const required = root.dataset.required === '1';
    const statusBoxes = [...root.querySelectorAll('[data-odp-status-filter]')];

    const ink = color('ink');
    const surface = color('surface');

    const map = L.map(box, { zoomControl: true, attributionControl: true }).setView([-2.5, 118], 5);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);
    const renderer = L.canvas({ padding: 0.3, tolerance: 8 });
    const layer = L.featureGroup().addTo(map);

    /** @type {Map<number, {p: object, marker: L.CircleMarker}>} */
    let points = new Map();
    let fitted = false;
    let request = 0;

    // ODP dipilih: pie lebih besar dengan cincin tinta tebal. Biru tidak dipakai karena di peta ini biru berarti Dismantle.
    const style = (on) => (on ? { radius: 10, ring: ink } : { radius: 8, ring: null });

    const checkedStatuses = () => statusBoxes.filter((b) => b.checked).map((b) => b.value);

    /**
     * Tampilkan titik yang punya port berstatus yang dicentang; ODP yang sudah dipilih selalu tampil.
     * Pie hanya menggambar port berstatus yang dicentang.
     */
    function applyFilter() {
        const checked = checkedStatuses();
        let shown = 0;
        points.forEach(({ p, marker }) => {
            const visible = selected.has(p.id) || matchesStatuses(p.ports, checked);
            marker.options.slices = slices(p.ports, checked);
            if (layer.hasLayer(marker)) marker.redraw();
            if (visible) shown++;
            if (visible && !layer.hasLayer(marker)) marker.addTo(layer);
            if (!visible && layer.hasLayer(marker)) layer.removeLayer(marker);
        });
        return shown;
    }

    function tooltip(p) {
        if (p.taken_by) return `${p.kode} · sudah dipilih oleh: ${p.taken_by}`;
        const ports = STATUS.filter(([name]) => p.ports[name]).map(([name]) => `${name} ${p.ports[name]}`);
        return `${p.kode}${ports.length ? ' · ' + ports.join(', ') : ' · belum ada port'}`;
    }

    const takenMessage = (p) => say(`${p.kode} sudah dipilih oleh: ${p.taken_by}. Pilih ODP lain supaya kunjungan tersebar.`, true);
    const freeCount = () => [...points.values()].filter(({ p }) => !p.taken_by).length;

    function stations() {
        if (!stationsFrom) return JSON.parse(root.dataset.stations || '[]');
        return [...form.querySelectorAll(`input[name="${stationsFrom}"]:checked`)].map((i) => i.value);
    }

    function fit() {
        if (!layer.getLayers().length || !box.clientWidth) return;
        map.fitBounds(layer.getBounds(), { padding: [24, 24], maxZoom: 16 });
        fitted = true;
    }

    async function load() {
        const names = stations();
        const mine = ++request;
        if (!names.length) {
            replacePoints([]);
            say('Centang stasiun bertugas dulu, titik ODP-nya muncul di peta.');
            return;
        }
        say('Memuat titik ODP...');
        const url = new URL(root.dataset.url, location.origin);
        names.forEach((n) => url.searchParams.append('stasiun[]', n));
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error(String(res.status));
            const data = await res.json();
            if (mine !== request) return;
            replacePoints(data.points.filter((p) => !exclude.has(p.kode.toUpperCase())));
        } catch {
            if (mine === request) say('Titik ODP gagal dimuat. Periksa sinyal lalu buka ulang form ini.', true);
        }
    }

    function replacePoints(list) {
        layer.clearLayers();
        points = new Map();
        list.forEach((p) => {
            const marker = new PieMarker([p.lat, p.lng], { renderer, bubblingMouseEvents: false, slices: slices(p.ports, checkedStatuses()), muted: Boolean(p.taken_by), ...style(selected.has(p.id)) })
                .bindTooltip(tooltip(p), { direction: 'top', offset: [0, -10] })
                .on('click', () => (p.taken_by ? takenMessage(p) : toggle(p.id)));
            points.set(p.id, { p, marker });
        });
        // Pilihan dari stasiun yang tidak dicentang lagi, atau yang keburu dipilih sales lain, dibuang.
        [...selected].forEach((id) => { if (!points.has(id) || points.get(id).p.taken_by) selected.delete(id); });

        // Angka di tombol filter: jumlah port per status di stasiun yang dicentang.
        const totals = portTotals([...points.values()].map(({ p }) => p.ports));
        root.querySelectorAll('[data-odp-status-count]').forEach((n) => (n.textContent = String(totals[n.dataset.odpStatusCount])));

        applyFilter();
        fitted = false;
        fit();
        render();
    }

    function toggle(id, focus = false) {
        const item = points.get(id);
        if (!item) return;
        selected.has(id) ? selected.delete(id) : selected.add(id);
        item.marker.setStyle(style(selected.has(id)));
        // ODP yang dibatalkan bisa saja tidak lolos filter status, jadi disembunyikan lagi.
        applyFilter();
        if (focus) map.setView(item.marker.getLatLng(), Math.max(map.getZoom(), 17));
        render();
    }

    function say(text, isError = false) {
        status.textContent = text;
        status.classList.toggle('text-belum-red', isError);
        status.classList.toggle('text-slate-muted', !isError);
    }

    function render() {
        const ids = [...selected].filter((id) => points.has(id));
        count.textContent = String(ids.length);
        chips.replaceChildren(...ids.map((id) => {
            const li = el('li');
            const btn = el('button', undefined, 'ui-chip mono inline-flex min-h-8 items-center gap-1.5 font-semibold');
            btn.type = 'button';
            btn.setAttribute('aria-label', `Batalkan ${points.get(id).p.kode}`);
            btn.append(document.createTextNode(points.get(id).p.kode), el('span', '×', 'text-[13px] leading-none text-slate-faint'));
            btn.addEventListener('click', () => toggle(id));
            li.append(btn);
            return li;
        }));
        inputs.replaceChildren(...ids.map((id) => {
            const input = el('input');
            Object.assign(input, { type: 'hidden', name: 'odp_ids[]', value: String(id) });
            return input;
        }));

        const free = freeCount();
        if (points.size) {
            const shown = [...points.values()].filter(({ marker }) => layer.hasLayer(marker)).length;
            const scope = shown === points.size ? `${points.size} ODP berkoordinat di stasiun ini.` : `${shown} dari ${points.size} ODP tampil sesuai filter status.`;
            const taken = points.size - free ? ` ${points.size - free} sudah dipilih sales lain (pudar).` : '';
            const none = free ? (ids.length ? '' : ' Belum ada yang dipilih.') : ' Semua ODP sudah dipilih sales lain, clock-in tetap bisa tanpa ODP.';
            say(`${scope}${taken}${none}`, required && free > 0 && !ids.length);
        } else if (stations().length) {
            say(required
                ? 'Stasiun yang dipilih belum punya ODP berkoordinat. Clock-in tetap bisa tanpa ODP.'
                : 'Tidak ada ODP lain yang bisa ditambahkan di stasiun bertugas hari ini.');
        }

        // Wajib minimal satu bila ada titik yang bisa dipilih; form lain membaca penanda ini.
        root.toggleAttribute('data-odp-missing', free > 0 && ids.length === 0 && (required || !stationsFrom));
        form.querySelector('[data-odp-submit]')?.toggleAttribute('disabled', ids.length === 0);
        form.dispatchEvent(new CustomEvent('capture-refresh'));
    }

    // Cari kode ODP: hasil teratas dipilih dengan Enter, peta ikut berpindah.
    function search() {
        const q = find.value.trim().toUpperCase();
        if (!q) return [];
        return [...points.values()].filter((i) => i.p.kode.toUpperCase().includes(q))
            .sort((a, b) => a.p.kode.localeCompare(b.p.kode, undefined, { numeric: true }))
            .slice(0, 6);
    }

    function showResults() {
        const results = search();
        findList.replaceChildren(...results.map((i) => {
            const li = el('li', undefined, 'flex min-h-10 cursor-pointer items-center gap-2 px-2.5 text-[12px] hover:bg-page-ground');
            li.setAttribute('role', 'option');
            const on = selected.has(i.p.id);
            const note = i.p.taken_by ? `dipilih ${i.p.taken_by}` : on ? 'dipilih' : i.p.stasiun ?? '';
            const tone = i.p.taken_by ? 'text-slate-faint' : on ? 'font-semibold text-sky-action-deep' : 'text-slate-muted';
            li.append(el('span', i.p.kode, `mono font-semibold ${i.p.taken_by ? 'text-slate-faint' : 'text-ink'}`), el('span', note, `min-w-0 flex-1 truncate text-right text-[10.5px] ${tone}`));
            li.addEventListener('mousedown', (e) => {
                e.preventDefault();
                pick(i.p.id);
            });
            return li;
        }));
        findList.hidden = !results.length;
    }

    function pick(id) {
        const item = points.get(id);
        if (!item.p.taken_by && !selected.has(id)) {
            toggle(id, true);
        } else {
            map.setView(item.marker.getLatLng(), Math.max(map.getZoom(), 17));
            if (item.p.taken_by) takenMessage(item.p);
        }
        find.value = '';
        findList.hidden = true;
    }

    find.addEventListener('input', showResults);
    statusBoxes.forEach((box) => box.addEventListener('change', () => {
        applyFilter();
        render();
    }));
    find.addEventListener('blur', () => (findList.hidden = true));
    find.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        // Enter di kotak cari memilih ODP, bukan mengirim form.
        e.preventDefault();
        const first = search()[0];
        if (first) pick(first.p.id);
    });

    if (stationsFrom) {
        form.querySelectorAll(`input[name="${stationsFrom}"]`).forEach((input) => input.addEventListener('change', load));
    }

    // Titik lokasi sales, membantu memilih ODP terdekat. Warna tinta karena biru berarti ODP terpilih.
    if ('geolocation' in navigator) {
        navigator.geolocation.getCurrentPosition((pos) => {
            L.circleMarker([pos.coords.latitude, pos.coords.longitude], { radius: 6, color: surface, weight: 3, fillColor: ink, fillOpacity: 1, interactive: false }).addTo(map);
        }, () => {}, { enableHighAccuracy: true, maximumAge: 60000, timeout: 20000 });
    }

    // Peta di dalam pop up baru punya ukuran saat pop up dibuka.
    new ResizeObserver(() => {
        map.invalidateSize();
        if (!fitted) fit();
    }).observe(box);

    load();
}

// Pop up evidence: satu form untuk semua ODP, isinya diganti sesuai tombol yang ditekan.
const evidence = document.querySelector('[data-odp-evidence-form]');
if (evidence) {
    const title = evidence.querySelector('[data-evidence-title]');
    const distance = evidence.querySelector('[data-evidence-distance]');
    const radius = Number(evidence.dataset.radius);
    const lat = evidence.querySelector('[data-lat]');
    const lng = evidence.querySelector('[data-lng]');
    const photo = evidence.querySelector('[data-photo-input]');
    let target = null;

    const meters = (a, b) => {
        const rad = Math.PI / 180;
        const h = Math.sin(((b[0] - a[0]) * rad) / 2) ** 2
            + Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * Math.sin(((b[1] - a[1]) * rad) / 2) ** 2;
        return 6371000 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
    };

    function check() {
        if (!target || lat.value === '') {
            distance.hidden = true;
            delete evidence.dataset.blocked;
            return;
        }
        const d = Math.round(meters([Number(lat.value), Number(lng.value)], target));
        const far = d > radius;
        distance.hidden = false;
        distance.textContent = far
            ? `Kamu sekitar ${d.toLocaleString('id-ID')} m dari ODP, maksimal ${radius} m. Dekati titik ODP lalu tekan "Coba baca lokasi lagi".`
            : `Jarak ke ODP sekitar ${d.toLocaleString('id-ID')} m (maksimal ${radius} m).`;
        distance.className = `ui-note ${far ? 'ui-note-belum' : 'ui-note-hadir'}`;
        far ? (evidence.dataset.blocked = '1') : delete evidence.dataset.blocked;
        evidence.querySelector('[data-geo-retry]')?.classList.toggle('hidden', !far);
        evidence.dispatchEvent(new CustomEvent('capture-refresh'));
    }

    evidence.addEventListener('geo-ready', check);

    document.querySelectorAll('[data-evidence-action]').forEach((btn) => btn.addEventListener('click', () => {
        evidence.action = btn.dataset.evidenceAction;
        title.textContent = btn.dataset.evidenceKode;
        target = [Number(btn.dataset.evidenceLat), Number(btn.dataset.evidenceLng)];
        // Foto lama dari ODP lain dibuang; lokasi dibaca ulang karena sales sudah berpindah tempat.
        photo.value = '';
        evidence.querySelector('[data-photo-preview]')?.classList.add('hidden');
        evidence.querySelectorAll('[data-photo-empty]').forEach((n) => n.classList.remove('hidden'));
        evidence.querySelector('[data-photo-retake]')?.classList.add('hidden');
        lat.value = lng.value = '';
        check();
        evidence.querySelector('[data-geo-retry]')?.click();
    }));
}
