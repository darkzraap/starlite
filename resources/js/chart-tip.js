// Tooltip grafik di halaman Ringkasan: muncul saat kursor atau fokus keyboard ada di kolom atau batang ber-data-tip.
// Angkanya hanya pelengkap; semua angka juga ada di tabel di bawah grafik.
// Isi dari data-tip: [[label, nilai, warna|null], ...]. Ditulis dengan textContent, bukan HTML.
const tip = document.querySelector('[data-chart-tip]');
if (tip) {
    let current = null;

    const render = (el) => {
        tip.replaceChildren();
        const title = document.createElement('p');
        title.className = 'mb-1 font-semibold text-slate-muted';
        title.textContent = el.dataset.tipTitle || '';
        tip.append(title);
        JSON.parse(el.dataset.tip || '[]').forEach(([label, value, color]) => {
            const row = document.createElement('p');
            row.className = 'flex items-center gap-1.5 leading-5';
            const key = document.createElement('span');
            key.className = 'inline-block h-0.5 w-2.5 shrink-0 rounded-full';
            key.style.background = color || 'transparent';
            const strong = document.createElement('strong');
            strong.className = 'font-bold tabular-nums text-ink';
            strong.textContent = value;
            const name = document.createElement('span');
            name.className = 'text-slate-body';
            name.textContent = label;
            row.append(key, strong, name);
            tip.append(row);
        });
    };

    const place = (x, y) => {
        const { width, height } = tip.getBoundingClientRect();
        const left = Math.min(Math.max(8, x + 12), innerWidth - width - 8);
        const top = y - height - 12 < 8 ? y + 16 : y - height - 12;
        tip.style.left = `${left}px`;
        tip.style.top = `${top}px`;
    };

    const show = (el, x, y) => {
        if (current !== el) {
            current = el;
            render(el);
        }
        tip.classList.remove('hidden');
        place(x, y);
    };
    const hide = () => {
        current = null;
        tip.classList.add('hidden');
    };

    document.addEventListener('pointermove', (e) => {
        const el = e.target.closest?.('[data-tip]');
        if (el) show(el, e.clientX, e.clientY);
        else if (current) hide();
    });
    document.addEventListener('focusin', (e) => {
        const el = e.target.closest?.('[data-tip]');
        if (!el) return hide();
        const r = el.getBoundingClientRect();
        show(el, r.left + r.width / 2, r.top);
    });
    document.addEventListener('focusout', hide);
    addEventListener('scroll', hide, { passive: true });
}
