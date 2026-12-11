// Kerangka aplikasi: sembunyikan sidebar (desktop), bottom sheet menu (HP), dan dialog konfirmasi.
import './pwa.js';

const body = document.body;
const sidebar = document.getElementById('appSidebar');
const backdrop = document.getElementById('sidebarBackdrop');
const menuButtons = document.querySelectorAll('[data-sheet-toggle]');

function setSheet(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('sheet-open', open);
    backdrop?.classList.toggle('hidden', !open);
    menuButtons.forEach((btn) => btn.setAttribute('aria-expanded', String(open)));
    if (open) sidebar.querySelector('a, button')?.focus();
}

menuButtons.forEach((btn) =>
    btn.addEventListener('click', () => setSheet(!sidebar.classList.contains('sheet-open'))),
);
document.querySelectorAll('[data-sheet-close]').forEach((el) => el.addEventListener('click', () => setSheet(false)));
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && sidebar?.classList.contains('sheet-open')) setSheet(false);
});

const COLLAPSE_KEY = 'starlite.sidebarCollapsed';
if (localStorage.getItem(COLLAPSE_KEY) === '1') body.classList.add('sidebar-collapsed');
document.querySelectorAll('[data-sidebar-collapse]').forEach((btn) =>
    btn.addEventListener('click', () => {
        const collapsed = btn.dataset.sidebarCollapse === 'hide';
        body.classList.toggle('sidebar-collapsed', collapsed);
        localStorage.setItem(COLLAPSE_KEY, collapsed ? '1' : '0');
    }),
);

// Tombol dengan data-confirm membuka <dialog id="confirmDialog"> dan mengirim form tujuannya.
const dialog = document.getElementById('confirmDialog');
document.querySelectorAll('[data-confirm]').forEach((btn) =>
    btn.addEventListener('click', () => {
        if (!dialog) return;
        dialog.querySelector('[data-confirm-title]').textContent = btn.dataset.confirmTitle || 'Yakin?';
        dialog.querySelector('[data-confirm-body]').textContent = btn.dataset.confirm;
        dialog.querySelector('[data-confirm-ok]').textContent = btn.dataset.confirmOk || 'Hapus';
        dialog.querySelector('form').action = btn.dataset.confirmAction;
        // data-confirm-password: aksinya meminta password dulu (mis. hapus akun).
        const passwordField = dialog.querySelector('[data-confirm-password-field]');
        const needsPassword = btn.hasAttribute('data-confirm-password');
        passwordField.hidden = !needsPassword;
        const passwordInput = passwordField.querySelector('input');
        passwordInput.disabled = !needsPassword;
        passwordInput.value = '';
        // Bawaan DELETE dan tombol merah. data-confirm-method="POST" untuk aksi biasa dengan tombol biru.
        const isPost = btn.dataset.confirmMethod === 'POST';
        const methodInput = dialog.querySelector('input[name="_method"]');
        if (methodInput) methodInput.disabled = isPost;
        const ok = dialog.querySelector('[data-confirm-ok]');
        ok.classList.toggle('ui-btn-danger-solid', !isPost);
        ok.classList.toggle('ui-btn-primary', isPost);
        dialog.showModal();
    }),
);
dialog?.querySelector('[data-confirm-cancel]')?.addEventListener('click', () => dialog.close());
// Tombol konfirmasi ber-data-keep-scroll: posisi gulir dipertahankan setelah aksinya dikirim.
document.querySelectorAll('[data-confirm]').forEach((btn) =>
    btn.addEventListener('click', () => {
        if (dialog) dialog.dataset.keepScroll = btn.hasAttribute('data-keep-scroll') ? '1' : '';
    }),
);

// Form ber-data-keep-scroll: setelah dikirim, halaman dimuat ulang di posisi gulir yang sama, bukan kembali ke atas.
// Pesan hasilnya (di atas halaman) dibuat melayang di bawah header supaya tetap terbaca.
const SCROLL_KEY = 'starlite-keep-scroll';
document.addEventListener('submit', (e) => {
    const form = e.target;
    const keep = form.matches('[data-keep-scroll]') || (form.closest('#confirmDialog') && dialog?.dataset.keepScroll === '1');
    if (!keep) return;
    try {
        sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ path: location.pathname, y: window.scrollY, at: Date.now() }));
    } catch {}
}, true);
(() => {
    let saved = null;
    try {
        saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) || 'null');
        sessionStorage.removeItem(SCROLL_KEY);
    } catch {}
    if (!saved || saved.path !== location.pathname || Date.now() - saved.at > 60000) return;

    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    const go = () => window.scrollTo(0, saved.y);
    go();
    window.addEventListener('load', go, { once: true });

    document.querySelectorAll('[data-flash]').forEach((note) => {
        note.classList.add('ui-flash-float');
        const hide = () => note.remove();
        note.addEventListener('click', hide);
        if (note.getAttribute('role') === 'status') setTimeout(hide, 5000);
    });
})();
// Tombol kirim form dikunci setelah diklik agar impor tidak terkirim dua kali.
document.querySelectorAll('form[data-lock-submit]').forEach((form) =>
    form.addEventListener('submit', () => {
        const btn = form.querySelector('[type="submit"]');
        if (!btn) return;
        btn.disabled = true;
        if (btn.dataset.busyLabel) btn.textContent = btn.dataset.busyLabel;
    }),
);

// Lihat/sembunyikan password.
// Form akun: kolom PIC berganti sesuai role. Kolom yang disembunyikan dinonaktifkan supaya tidak ikut terkirim.
const roleSelect = document.querySelector('[data-role-select]');
if (roleSelect) {
    roleSelect.addEventListener('change', () => document.querySelectorAll('[data-role-field]').forEach((box) => {
        const on = (box.dataset.roleField === 'pic') === (roleSelect.value === 'PIC');
        box.hidden = !on;
        box.querySelectorAll('input, select').forEach((field) => (field.disabled = !on));
    }));
}

document.querySelectorAll('[data-toggle-password]').forEach((btn) =>
    btn.addEventListener('click', () => {
        const input = document.getElementById(btn.dataset.togglePassword);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Sembunyikan' : 'Lihat';
        btn.setAttribute('aria-pressed', String(show));
    }),
);

if (document.querySelector('[data-clock-form], [data-live-clock]')) {
    import('./clock.js');
}
if (document.querySelector('[data-route-map]')) {
    import('./map.js');
}
if (document.querySelector('[data-gps-tracker]')) {
    import('./tracker.js');
}
if (document.querySelector('[data-odp-table]')) {
    import('./odp-edit.js');
}
if (document.getElementById('odpMap')) {
    import('./odp-map.js');
}
if (document.querySelector('[data-freeze-panel]')) {
    import('./freeze.js');
}
if (document.querySelector('[data-odp-plan-map]')) {
    import('./odp-plan-map.js');
}
if (document.querySelector('[data-odp-picker], [data-odp-evidence-form]')) {
    import('./odp-picker.js');
}
if (document.querySelector('[data-house-form]')) {
    import('./odp-house.js');
}
if (document.getElementById('salesSummary')) {
    import('./sales-summary.js');
}
if (document.querySelector('[data-chart-tip]')) {
    import('./chart-tip.js');
}
if (document.querySelector('canvas[data-chart]')) {
    import('./overview-charts.js');
}

// Tombol dengan data-copy menyalin teksnya ke clipboard (untuk ditempel ke WhatsApp).
document.querySelectorAll('[data-copy]').forEach((btn) =>
    btn.addEventListener('click', async () => {
        const original = btn.textContent;
        try {
            await navigator.clipboard.writeText(btn.dataset.copy);
            btn.textContent = 'Tersalin';
        } catch {
            btn.textContent = 'Gagal menyalin';
        }
        setTimeout(() => (btn.textContent = original), 1800);
    }),
);

// Kelompok menu sidebar bisa dilipat; pilihan diingat per kelompok. Kelompok yang memuat halaman aktif selalu terbuka.
const NAV_KEY = 'starlite.navClosed';
let navClosed = [];
try { navClosed = JSON.parse(localStorage.getItem(NAV_KEY) || '[]'); } catch { navClosed = []; }
document.querySelectorAll('details[data-nav-group]').forEach((group) => {
    const name = group.dataset.navGroup;
    group.open = !navClosed.includes(name) || !!group.querySelector('[aria-current="page"]');
    group.addEventListener('toggle', () => {
        navClosed = navClosed.filter((n) => n !== name);
        if (!group.open) navClosed.push(name);
        localStorage.setItem(NAV_KEY, JSON.stringify(navClosed));
    });
});

// Filter per kolom (di server): kolom dengan data-filter="kunci" mendapat isian di bawah kepalanya.
// Enter atau tombol Cari memuat ulang halaman dengan ?f[kunci]=teks, jadi hasilnya berlaku untuk semua halaman tabel.
const FILTER_PREFIX = 'f[';
const currentFilters = () => [...new URL(location.href).searchParams].filter(([name]) => name.startsWith(FILTER_PREFIX));

function goWithFilters(filters) {
    const url = new URL(location.href);
    [...url.searchParams.keys()].filter((name) => name.startsWith(FILTER_PREFIX) || name === 'page').forEach((name) => url.searchParams.delete(name));
    filters.forEach(([key, value]) => url.searchParams.set(`${FILTER_PREFIX}${key}]`, value));
    const loadingDialog = document.getElementById('pageLoading');
    if (loadingDialog && !loadingDialog.open) loadingDialog.showModal();
    location.assign(url);
}

document.querySelectorAll('table.ui-table').forEach((table) => {
    if (!table.tHead?.querySelector('th[data-filter]')) return;

    // Kepala kolom paling bawah untuk tiap kolom, supaya colspan dan rowspan tetap sejajar dengan isi tabel.
    const columns = [];
    [...table.tHead.rows].forEach((tr, r) => {
        let col = 0;
        [...tr.cells].forEach((th) => {
            while (columns[col]?.until > r) col++;
            for (let i = 0; i < th.colSpan; i++) columns[col++] = { th, until: r + th.rowSpan };
        });
    });

    const active = new Map(currentFilters().map(([name, value]) => [name.slice(FILTER_PREFIX.length, -1), value]));
    const filterRow = document.createElement('tr');
    filterRow.className = 'ui-filter-row';
    const inputs = columns.map(({ th }) => {
        const cell = document.createElement('th');
        if (th.classList.contains('ui-col-end')) cell.classList.add('ui-col-end');
        filterRow.append(cell);
        const key = th.dataset.filter;
        if (!key) return null;
        const input = document.createElement('input');
        input.type = 'search';
        input.className = 'ui-filter-input';
        input.placeholder = 'Filter';
        input.value = active.get(key) ?? '';
        input.setAttribute('aria-label', 'Filter kolom ' + (th.dataset.filterLabel || th.textContent.trim()));
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                apply();
            }
        });
        cell.append(input);
        return { key, input };
    }).filter(Boolean);
    table.tHead.append(filterRow);

    const apply = () => goWithFilters(inputs.map(({ key, input }) => [key, input.value.trim()]).filter(([, value]) => value));

    // Bar di atas tabel: keterangan, jumlah filter aktif, tombol Cari dan Reset di pojok kanan.
    const bar = document.createElement('div');
    bar.className = 'ui-filter-bar';
    const note = document.createElement('p');
    note.className = 'ui-filter-note';
    note.textContent = active.size
        ? `${active.size} filter kolom aktif, berlaku untuk semua halaman.`
        : 'Filter per kolom berlaku untuk semua halaman. Ketik lalu tekan Enter atau Cari.';
    const search = document.createElement('button');
    search.type = 'button';
    search.className = 'ui-btn ui-btn-primary ui-btn-touch';
    search.textContent = 'Cari';
    search.addEventListener('click', apply);
    const reset = document.createElement('button');
    reset.type = 'button';
    reset.className = 'ui-btn ui-btn-touch';
    reset.textContent = 'Reset';
    reset.disabled = active.size === 0;
    reset.addEventListener('click', () => goWithFilters([]));
    const actions = document.createElement('div');
    actions.className = 'flex shrink-0 gap-1.5';
    actions.append(search, reset);
    bar.append(note, actions);
    (table.closest('.ui-table-wrap') ?? table).before(bar);
});

// Form GET lain di halaman yang sama (cari, tanggal, status) membawa filter kolom yang sedang aktif.
document.querySelectorAll('form[method="GET" i], form:not([method])').forEach((form) => {
    const target = new URL(form.action || location.href, location.href);
    if (target.pathname !== location.pathname) return;
    form.addEventListener('submit', () => {
        form.querySelectorAll('input[data-carried-filter]').forEach((input) => input.remove());
        currentFilters().forEach(([name, value]) => {
            if (form.elements.namedItem(name)) return;
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            input.dataset.carriedFilter = '';
            form.append(input);
        });
    });
});

// Foto absen: thumbnail dibuka besar di pop up. Thumbnail yang gagal dimuat tetap berperilaku sebagai tautan biasa.
const photoDialog = document.getElementById('photoDialog');
if (photoDialog) {
    const large = photoDialog.querySelector('[data-photo-large]');
    const status = photoDialog.querySelector('[data-photo-status]');
    large.addEventListener('load', () => { status.hidden = true; large.hidden = false; });
    large.addEventListener('error', () => { status.textContent = 'Foto tidak bisa dimuat.'; });
    photoDialog.addEventListener('click', (e) => { if (e.target === photoDialog) photoDialog.close(); });

    document.querySelectorAll('a[data-photo]').forEach((link) => {
        const thumb = link.querySelector('img');
        const markFailed = () => { link.dataset.failed = ''; };
        thumb.addEventListener('error', markFailed);
        if (thumb.complete && thumb.getAttribute('loading') !== 'lazy' && !thumb.naturalWidth) markFailed();

        link.addEventListener('click', (e) => {
            if (link.dataset.failed !== undefined || e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            photoDialog.querySelector('#photoTitle').textContent = link.dataset.photoTitle;
            status.textContent = 'Memuat foto...';
            status.hidden = false;
            large.hidden = true;
            large.alt = link.dataset.photoTitle;
            large.removeAttribute('src');
            large.src = link.dataset.photo;
            photoDialog.showModal();
        });
    });
}

// Loading di tengah layar selama pindah halaman. Memakai <dialog> supaya berada di atas dialog lain.
const loading = document.getElementById('pageLoading');
if (loading) {
    const show = () => { if (!loading.open) loading.showModal(); };
    loading.addEventListener('cancel', (e) => e.preventDefault());

    window.addEventListener('click', (e) => {
        const link = e.target.closest?.('a[href]');
        if (!link || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        if (link.target === '_blank' || link.hasAttribute('download') || link.dataset.noLoading !== undefined) return;
        const url = new URL(link.href, location.href);
        const samePage = url.pathname === location.pathname && url.search === location.search;
        if (url.origin !== location.origin || (samePage && url.hash)) return;
        show();
    });
    window.addEventListener('submit', (e) => {
        if (!e.defaultPrevented && e.target.method !== 'dialog' && e.target.target !== '_blank') show();
    });
    // Tombol Kembali memulihkan halaman dari cache, jadi loading harus ditutup lagi.
    window.addEventListener('pageshow', () => loading.close());
}

// Pop up form (halaman Absen sales): data-dialog-open membuka, data-dialog-close menutup, data-auto-open dibuka saat halaman dimuat (mis. setelah galat validasi).
document.querySelectorAll('[data-dialog-open]').forEach((btn) =>
    btn.addEventListener('click', () => document.getElementById(btn.dataset.dialogOpen)?.showModal()),
);
document.querySelectorAll('dialog [data-dialog-close]').forEach((btn) =>
    btn.addEventListener('click', () => btn.closest('dialog').close()),
);
document.querySelectorAll('dialog[data-auto-open]').forEach((d) => d.showModal());

// Tombol "Refresh page" di halaman Absen sales: memuat ulang data jam, status, dan riwayat.
document.querySelectorAll('[data-refresh-page]').forEach((btn) =>
    btn.addEventListener('click', () => window.location.reload()),
);
