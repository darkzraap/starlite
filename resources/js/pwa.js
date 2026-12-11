// PWA: daftarkan service worker, tombol "Install aplikasi" di halaman sales, dan pengecekan izin lokasi.
// Dimuat langsung oleh app.js (bukan dynamic import) supaya event beforeinstallprompt tidak terlewat.

const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// ---------- Tombol pasang aplikasi ----------
const LATER_KEY = 'starlite-pwa-later';
const LATER_DAYS = 3;
const INSTALLED_KEY = 'starlite-pwa-installed';
let installPrompt = window.__installPrompt || null;

// Selama dibuka lewat browser, kartunya tampil. Disembunyikan kalau sudah dipasang atau sales memilih "Nanti".
const updateCard = () => {
    const el = document.querySelector('[data-pwa-card]');
    if (!el) return;
    el.hidden = isStandalone()
        || localStorage.getItem(INSTALLED_KEY) === '1'
        || Number(localStorage.getItem(LATER_KEY) || 0) > Date.now();
};

window.addEventListener('beforeinstallprompt', (event) => {
    // Tahan pop up bawaan browser; dipakai saat sales menekan tombol Install aplikasi.
    event.preventDefault();
    installPrompt = event;
    // Browser menawarkan pasang lagi berarti aplikasinya belum (atau tidak lagi) terpasang.
    localStorage.removeItem(INSTALLED_KEY);
    updateCard();
});
window.addEventListener('appinstalled', () => {
    installPrompt = null;
    localStorage.setItem(INSTALLED_KEY, '1');
    updateCard();
});

function showInstallHelp() {
    const dialog = document.getElementById('pwaHelpDialog');
    if (!dialog) return;
    const shown = { insecure: !window.isSecureContext, ios: isIos, android: !isIos };
    dialog.querySelectorAll('[data-pwa-help]').forEach((part) => {
        part.hidden = !shown[part.dataset.pwaHelp];
    });
    dialog.showModal();
}

function setupInstallCard() {
    const el = document.querySelector('[data-pwa-card]');
    if (!el) return;
    updateCard();

    el.querySelector('[data-pwa-install]').addEventListener('click', async () => {
        const prompt = installPrompt;
        installPrompt = null;
        window.__installPrompt = null;
        if (!prompt) return showInstallHelp();
        try {
            prompt.prompt();
            await prompt.userChoice;
        } catch {
            showInstallHelp();
        }
    });
    el.querySelector('[data-pwa-later]').addEventListener('click', () => {
        localStorage.setItem(LATER_KEY, String(Date.now() + LATER_DAYS * 86400000));
        updateCard();
    });
}

// ---------- Izin lokasi ----------
async function setupGeoPermission() {
    const notes = document.querySelectorAll('[data-geo-permission]');
    if (!notes.length || !navigator.permissions?.query || !('geolocation' in navigator)) return;

    document.querySelectorAll('[data-geo-help]').forEach((help) => {
        help.hidden = (help.dataset.geoHelp === 'ios') !== isIos;
    });

    let status;
    try {
        status = await navigator.permissions.query({ name: 'geolocation' });
    } catch {
        return;
    }
    const render = () => notes.forEach((note) => {
        note.hidden = note.dataset.geoPermission !== status.state;
    });
    render();
    status.addEventListener('change', render);

    document.querySelector('[data-geo-ask]')?.addEventListener('click', (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        btn.textContent = 'Menunggu izin...';
        navigator.geolocation.getCurrentPosition(
            () => render(),
            () => {
                btn.disabled = false;
                btn.textContent = 'Izinkan akses lokasi';
                render();
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 60000 },
        );
    });
    // Setelah izin diubah di pengaturan HP, muat ulang supaya browser membaca izin yang baru.
    document.querySelector('[data-geo-recheck]')?.addEventListener('click', () => location.reload());
}

setupInstallCard();
setupGeoPermission();
