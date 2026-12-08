// Clustering titik ODP tanpa pustaka tambahan, supaya peta tetap ringan walau berisi puluhan ribu ODP.
// Titik dikelompokkan per kotak grid berukuran tetap dalam piksel layar, hanya untuk area yang sedang terlihat.
// Mulai zoom SPLIT_ZOOM semua titik tampil satu per satu (tetap hanya yang ada di layar).

import L from 'leaflet';
import { color, PieMarker, slices, STATUS } from './odp-pie.js';

const CELL = 64;
const SPLIT_ZOOM = 17;

const ink = color('ink');
const fmtCount = (n) => (n >= 1000 ? `${(n / 1000).toFixed(n >= 10000 ? 0 : 1).replace('.', ',').replace(',0', '')}rb` : String(n));

// Cluster: pie gabungan status port, dengan lingkaran putih berisi jumlah ODP di tengahnya.
const ClusterMarker = PieMarker.extend({
    _updatePath() {
        PieMarker.prototype._updatePath.call(this);
        const canvas = this._renderer;
        if (!canvas._drawing || this._empty()) return;
        const ctx = canvas._ctx;
        const { x, y } = this._point;
        ctx.beginPath();
        ctx.arc(x, y, this._radius * 0.62, 0, Math.PI * 2);
        ctx.fillStyle = '#fff';
        ctx.fill();
        ctx.fillStyle = ink;
        ctx.font = `700 ${this._radius >= 18 ? 11 : 10}px "Plus Jakarta Sans", sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(this.options.label, x, y + 0.5);
    },
});

/**
 * @param {L.Map} map
 * @param {Array<{lat: number, lng: number, ports: object}>} points
 * @param {{renderer: L.Canvas, checked: string[]|null, popup: Function, popupOptions: object}} options
 * @returns {{reveal: (index: number) => void}}
 */
export function clusterLayer(map, points, { renderer, checked, popup, popupOptions }) {
    const layer = L.layerGroup().addTo(map);
    // Posisi piksel di zoom 0, dihitung sekali. Di zoom z cukup dikali 2^z.
    const base = points.map((p) => map.project([p.lat, p.lng], 0));
    const singles = new Map();
    let shown = new Map();

    function single(i) {
        if (!singles.has(i)) {
            const p = points[i];
            singles.set(i, new PieMarker([p.lat, p.lng], { renderer, radius: 8, slices: slices(p.ports, checked), bubblingMouseEvents: false })
                .bindPopup(() => popup(p), popupOptions));
        }
        return singles.get(i);
    }

    function cluster(members, zoom) {
        const ports = Object.fromEntries(STATUS.map(([name]) => [name, 0]));
        let x = 0;
        let y = 0;
        const bounds = L.latLngBounds([]);
        members.forEach((i) => {
            STATUS.forEach(([name]) => (ports[name] += points[i].ports[name] ?? 0));
            x += base[i].x;
            y += base[i].y;
            bounds.extend([points[i].lat, points[i].lng]);
        });
        const at = map.unproject(L.point(x / members.length, y / members.length), 0);
        const radius = Math.min(24, 13 + Math.log10(members.length) * 4);
        return new ClusterMarker(at, { renderer, radius, slices: slices(ports, checked), label: fmtCount(members.length), bubblingMouseEvents: false })
            .on('click', () => {
                // Minimal naik satu zoom, paling jauh sampai titiknya terpisah.
                const fit = map.getBoundsZoom(bounds, false, L.point(80, 80));
                map.flyTo(bounds.getCenter(), Math.min(Math.max(fit, zoom + 1), SPLIT_ZOOM), { duration: 0.4 });
            });
    }

    function render() {
        const zoom = map.getZoom();
        const scale = 2 ** zoom;
        // Area terlihat ditambah satu kotak di tiap sisi supaya titik di tepi tidak berkedip saat digeser.
        const view = map.getPixelBounds();
        const minX = view.min.x - CELL;
        const minY = view.min.y - CELL;
        const maxX = view.max.x + CELL;
        const maxY = view.max.y + CELL;

        const cells = new Map();
        for (let i = 0; i < base.length; i++) {
            const px = base[i].x * scale;
            const py = base[i].y * scale;
            if (px < minX || px > maxX || py < minY || py > maxY) continue;
            const key = zoom >= SPLIT_ZOOM ? `p${i}` : `${Math.floor(px / CELL)}:${Math.floor(py / CELL)}`;
            const cell = cells.get(key);
            cell ? cell.push(i) : cells.set(key, [i]);
        }

        // Titik tunggal dipakai ulang (popup yang terbuka tidak tertutup), cluster dibuat baru per zoom.
        const next = new Map();
        cells.forEach((members, key) => {
            const id = members.length === 1 ? `p${members[0]}` : `c${zoom}:${key}`;
            next.set(id, shown.get(id) ?? (members.length === 1 ? single(members[0]) : cluster(members, zoom)));
        });
        shown.forEach((marker, id) => { if (!next.has(id)) layer.removeLayer(marker); });
        next.forEach((marker, id) => { if (!shown.has(id)) layer.addLayer(marker); });
        shown = next;
    }

    map.on('moveend', render);
    render();

    return {
        /** Pusatkan peta ke satu titik di zoom yang sudah tidak dikelompokkan, lalu buka popup-nya. */
        reveal(index) {
            const p = points[index];
            map.closePopup();
            map.setView([p.lat, p.lng], Math.max(map.getZoom(), SPLIT_ZOOM + 1), { animate: false });
            render();
            single(index).openPopup();
        },
    };
}
