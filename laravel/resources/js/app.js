// Kerangka aplikasi: sembunyikan sidebar (desktop), bottom sheet menu (HP), dan dialog konfirmasi.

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
