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
let installPrompt = null;

const card = () => document.querySelector('[data-pwa-card]');
const postponed = () => Number(localStorage.getItem(LATER_KEY) || 0) > Date.now();
const showCard = (show) => {
    const el = card();
    if (el) el.hidden = !show || isStandalone() || postponed();
};

window.addEventListener('beforeinstallprompt', (event) => {
    // Tahan pop up bawaan browser; dipakai saat sales menekan tombol Install aplikasi.
    event.preventDefault();
    installPrompt = event;
    showCard(true);
});
window.addEventListener('appinstalled', () => {
    installPrompt = null;
    showCard(false);
});

function setupInstallCard() {
    const el = card();
    if (!el) return;
    // iPhone tidak mengirim beforeinstallprompt: tampilkan kartu dengan langkah manual.
    if (isIos) showCard(true);
    if (installPrompt) showCard(true);

    el.querySelector('[data-pwa-install]').addEventListener('click', async () => {
        if (installPrompt) {
            try {
                installPrompt.prompt();
                const { outcome } = await installPrompt.userChoice;
                if (outcome === 'accepted') showCard(false);
            } catch {
                // Browser menolak (mis. pop up pasang sudah pernah dipakai): sales bisa memasang lewat menu browser.
            }
            installPrompt = null;
            return;
        }
        document.getElementById('pwaIosDialog')?.showModal();
    });
    el.querySelector('[data-pwa-later]').addEventListener('click', () => {
        localStorage.setItem(LATER_KEY, String(Date.now() + LATER_DAYS * 86400000));
        showCard(false);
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
