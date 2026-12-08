// Halaman absen sales: jam lokal, foto selfie, lokasi GPS, kolom Customer ID, dan kunci tombol kirim.

import { zonedTime } from './time.js';

const MAX_PHOTO_SIDE = 1280;

document.querySelectorAll('[data-live-clock]').forEach((el) => {
    const tick = () => (el.textContent = zonedTime(el.dataset.tz));
    tick();
    setInterval(tick, 1000);
});

// Foto HP bisa 5-10 MB; diperkecil di browser supaya lolos batas upload server dan cepat di sinyal lemah.
async function shrinkPhoto(file) {
    if (!file.type.startsWith('image/') || typeof DataTransfer === 'undefined') return file;
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_PHOTO_SIDE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
        return blob ? new File([blob], 'selfie.jpg', { type: 'image/jpeg' }) : file;
    } catch {
        return file;
    }
}

document.querySelectorAll('[data-clock-form]').forEach((form) => {
    const submit = form.querySelector('[data-requires-capture]');
    const photoInput = form.querySelector('[data-photo-input]');
    const preview = form.querySelector('[data-photo-preview]');
    const retake = form.querySelector('[data-photo-retake]');
    const lat = form.querySelector('[data-lat]');
    const lng = form.querySelector('[data-lng]');
    const geoStatus = form.querySelector('[data-geo-status]');
    const geoDetail = form.querySelector('[data-geo-detail]');
    const geoBox = form.querySelector('[data-geo-box]');
    const geoRetry = form.querySelector('[data-geo-retry]');
    const opensAt = submit?.dataset.opensAt;
    const tz = document.querySelector('[data-live-clock]')?.dataset.tz;

    function isOpen() {
        return !opensAt || !tz || zonedTime(tz).slice(0, 5) >= opensAt;
    }

    function refresh() {
        if (!submit || submit.dataset.sending) return;
        // GPS terputus mengunci clock-out sampai disambung ulang (aturan aplikasi lama).
        const gpsOk = !document.body.dataset.gpsDisconnected;
        // data-blocked: syarat lain belum terpenuhi (evidence ODP belum lengkap, atau terlalu jauh dari ODP).
        // data-odp-missing: ada titik ODP tetapi belum ada yang dipilih.
        const odpOk = form.dataset.blocked === undefined && !form.querySelector('[data-odp-missing]');
        const ready = photoInput.files.length > 0 && lat.value !== '' && isOpen() && gpsOk && odpOk;
        submit.disabled = !ready;
    }
    if (opensAt) setInterval(refresh, 15000);
    window.addEventListener('gps-state', refresh);
    form.addEventListener('capture-refresh', refresh);
    form.addEventListener('submit', () => (submit.dataset.sending = '1'));

    photoInput?.addEventListener('change', async () => {
        const original = photoInput.files[0];
        if (!original) return refresh();
        const small = await shrinkPhoto(original);
        if (small !== original) {
            const dt = new DataTransfer();
            dt.items.add(small);
            photoInput.files = dt.files;
        }
        preview.src = URL.createObjectURL(photoInput.files[0]);
        preview.classList.remove('hidden');
        form.querySelectorAll('[data-photo-empty]').forEach((el) => el.classList.add('hidden'));
        retake.classList.remove('hidden');
        refresh();
    });
    retake?.addEventListener('click', () => photoInput.click());

    function setGeo(state, title, detail = '') {
        geoStatus.textContent = title;
        geoDetail.textContent = detail;
        geoBox.classList.toggle('border-hadir-edge', state === 'ok');
        geoBox.classList.toggle('bg-hadir-wash', state === 'ok');
        geoBox.classList.toggle('border-belum-edge', state === 'error');
        geoBox.classList.toggle('bg-belum-wash', state === 'error');
        geoStatus.classList.toggle('text-hadir-green', state === 'ok');
        geoStatus.classList.toggle('text-belum-red', state === 'error');
        geoRetry.classList.toggle('hidden', state !== 'error');
    }

    function readLocation() {
        if (!('geolocation' in navigator)) {
            setGeo('error', 'Browser ini tidak bisa membaca lokasi.', 'Buka lewat Chrome atau Safari terbaru.');
            return;
        }
        setGeo('wait', 'Membaca lokasi...');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                lat.value = pos.coords.latitude.toFixed(6);
                lng.value = pos.coords.longitude.toFixed(6);
                setGeo('ok', `Lokasi terbaca (akurasi ${Math.round(pos.coords.accuracy)} m)`, `${lat.value}, ${lng.value}`);
                form.dispatchEvent(new CustomEvent('geo-ready'));
                refresh();
            },
            (err) => {
                lat.value = lng.value = '';
                const reason = err.code === err.PERMISSION_DENIED
                    ? 'Izin lokasi ditolak. Izinkan lokasi untuk situs ini di pengaturan browser.'
                    : 'GPS belum dapat sinyal. Pindah ke tempat terbuka lalu coba lagi.';
                setGeo('error', 'Lokasi belum terbaca.', reason);
                refresh();
            },
            // Form evidence ODP butuh posisi saat ini, bukan posisi yang tersimpan.
            { enableHighAccuracy: true, timeout: 20000, maximumAge: form.dataset.freshLocation !== undefined ? 0 : 30000 },
        );
    }
    geoRetry?.addEventListener('click', readLocation);
    // Form evidence ODP membaca lokasi saat pop up dibuka, bukan saat halaman dimuat.
    if (form.dataset.freshLocation === undefined) readLocation();

    // Kolom Customer ID mengikuti angka Realisasi WO (aturan aplikasi lama).
    const woInput = form.querySelector('[data-cid-count]');
    const cidList = form.querySelector('[data-cid-list]');
    const cidEmpty = form.querySelector('[data-cid-empty]');
    if (woInput && cidList) {
        let values = JSON.parse(cidList.dataset.old || '[]');
        const render = () => {
            values = [...cidList.querySelectorAll('input')].map((i) => i.value).concat(values.slice(cidList.children.length));
            const n = Math.max(0, Math.min(50, parseInt(woInput.value, 10) || 0));
            cidList.replaceChildren(
                ...Array.from({ length: n }, (_, i) => {
                    const wrap = document.createElement('div');
                    const id = `cid_${i}`;
                    wrap.innerHTML = `<label for="${id}" class="sr-only">Customer ID ${i + 1}</label>`;
                    const input = document.createElement('input');
                    Object.assign(input, { id, name: 'cid[]', className: 'ui-input font-mono', placeholder: `CID ${i + 1}`, value: values[i] || '', required: true, autocomplete: 'off' });
                    wrap.append(input);
                    return wrap;
                }),
            );
            cidEmpty.classList.toggle('hidden', n > 0);
        };
        woInput.addEventListener('input', render);
        render();
    }

    refresh();
});

// Daftar stasiun bertugas: cari nama atau kota, dan ringkasan stasiun yang sudah dicentang.
document.querySelectorAll('[data-station-list]').forEach((list) => {
    const find = list.querySelector('[data-station-find]');
    const picked = list.querySelector('[data-station-picked]');
    const empty = list.querySelector('[data-station-empty]');
    const boxes = [...list.querySelectorAll('input[type="checkbox"]')];

    const summarize = () => {
        const names = boxes.filter((b) => b.checked).map((b) => b.value);
        if (picked) picked.textContent = names.length ? names.join(', ') : 'belum ada';
    };
    boxes.forEach((b) => b.addEventListener('change', summarize));

    find?.addEventListener('input', () => {
        const q = find.value.trim().toLowerCase();
        let shown = 0;
        list.querySelectorAll('[data-station-group]').forEach((group) => {
            let inGroup = 0;
            group.querySelectorAll('[data-station-option]').forEach((option) => {
                const match = !q || option.dataset.stationOption.includes(q);
                option.hidden = !match;
                if (match) inGroup++;
            });
            group.hidden = inGroup === 0;
            shown += inGroup;
        });
        if (empty) empty.hidden = shown > 0;
    });
    // Enter di kotak cari tidak mengirim form clock-in.
    find?.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
});
