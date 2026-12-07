// Titik ODP berbentuk pie: lingkaran dibagi sesuai jumlah port per status.
// Dipakai di ODP Maps dan di peta pilihan ODP halaman Absen, supaya warnanya sama persis.

import L from 'leaflet';

const css = getComputedStyle(document.documentElement);
export const color = (name) => css.getPropertyValue(`--color-${name}`).trim();

// Warna cerah khusus peta ODP, sama dengan titik di tombol filter status.
export const STATUS = [
    ['Terisi', color('map-terisi')],
    ['Kosong', color('map-kosong')],
    ['Isolir', color('map-isolir')],
    ['Dismantle', color('map-dismantle')],
];

/** Potongan pie: [warna, bagian 0..1] untuk status yang punya port. */
export function slices(ports) {
    const total = STATUS.reduce((sum, [name]) => sum + (ports[name] ?? 0), 0);
    return total ? STATUS.filter(([name]) => ports[name]).map(([name, fill]) => [fill, ports[name] / total]) : [];
}

/**
 * ODP lolos filter status bila semua port-nya berstatus yang dicentang (aturan ODP Maps).
 * Semua status dicentang berarti semua ODP tampil, termasuk yang belum punya port.
 */
export function matchesStatuses(ports, checked) {
    if (checked.length === STATUS.length) return true;
    const used = STATUS.filter(([name]) => ports[name]).map(([name]) => name);
    return used.length > 0 && used.every((name) => checked.includes(name));
}

/** Status tunggal ODP (semua port satu status), untuk angka di tombol filter. */
export function pureStatus(ports) {
    const used = STATUS.filter(([name]) => ports[name]).map(([name]) => name);
    return used.length === 1 ? used[0] : null;
}

const faint = color('slate-faint');

// Digambar di kanvas, bukan satu elemen HTML per titik, supaya ribuan ODP tetap ringan.
// options.ring: warna cincin tebal di luar pie (penanda ODP yang dipilih).
export const PieMarker = L.CircleMarker.extend({
    _updatePath() {
        const canvas = this._renderer;
        if (!canvas._drawing || this._empty()) return;
        const ctx = canvas._ctx;
        const { x, y } = this._point;
        const r = this._radius;
        const parts = this.options.slices;

        if (this.options.ring) {
            ctx.beginPath();
            ctx.arc(x, y, r + 4, 0, Math.PI * 2);
            ctx.fillStyle = this.options.ring;
            ctx.fill();
        }
        if (!parts.length) {
            ctx.beginPath();
            ctx.arc(x, y, r, 0, Math.PI * 2);
            ctx.fillStyle = faint;
            ctx.fill();
        }
        let start = -Math.PI / 2;
        parts.forEach(([fill, share]) => {
            const end = start + share * Math.PI * 2;
            ctx.beginPath();
            ctx.moveTo(x, y);
            ctx.arc(x, y, r, start, end);
            ctx.closePath();
            ctx.fillStyle = fill;
            ctx.fill();
            start = end;
        });
        ctx.beginPath();
        ctx.arc(x, y, r, 0, Math.PI * 2);
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#fff';
        ctx.stroke();
    },
});
