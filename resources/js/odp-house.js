// Pop up rumah di kartu Kunjungan ODP: satu form untuk tambah dan ubah rumah di semua ODP.
// Isinya diganti sesuai tombol yang ditekan. WO dan HC meminta CID, Ditolak meminta jenis penolakannya.
// Bagian yang tidak dipakai disembunyikan dan dinonaktifkan supaya tidak ikut terkirim.
// Saat menambah rumah, lokasi GPS dibaca otomatis dan ikut tersimpan. Saat mengubah, titik rumah tidak berubah.
const form = document.querySelector('[data-house-form]');
if (form) {
    const title = form.querySelector('[data-house-title]');
    const method = form.querySelector('[data-house-method]');
    const submit = form.querySelector('[data-house-submit]');
    const remove = form.querySelector('[data-house-delete]');
    const groups = form.querySelectorAll('[data-house-group]');
    const geoBox = form.querySelector('[data-house-geo-box]');
    const geoText = form.querySelector('[data-house-geo]');
    const geoRetry = form.querySelector('[data-house-geo-retry]');
    const coords = [form.querySelector('[data-house-lat]'), form.querySelector('[data-house-lng]'), form.querySelector('[data-house-acc]')];
    let reading = 0;

    const sync = () => {
        const hasil = form.querySelector('input[name="hasil"]:checked')?.value;
        const tolak = hasil === 'Ditolak' ? form.querySelector('input[name="tolak"]:checked')?.value : null;
        groups.forEach((group) => {
            // Satu grup bisa untuk beberapa pilihan, dipisah |. Bukan spasi, karena "Tidak berminat" mengandung spasi.
            const keys = group.dataset.houseGroup.split('|');
            const on = keys.includes(hasil) || keys.includes(tolak);
            group.hidden = !on;
            group.disabled = !on;
        });
    };
    form.addEventListener('change', (e) => {
        if (e.target.name === 'hasil' || e.target.name === 'tolak') sync();
    });

    const setGeo = (state, text) => {
        geoText.textContent = text;
        geoBox.classList.toggle('border-hadir-edge', state === 'ok');
        geoBox.classList.toggle('bg-hadir-wash', state === 'ok');
        geoBox.classList.toggle('border-belum-edge', state === 'error');
        geoBox.classList.toggle('bg-belum-wash', state === 'error');
        geoText.classList.toggle('text-hadir-green', state === 'ok');
        geoText.classList.toggle('text-belum-red', state === 'error');
        geoRetry.hidden = state !== 'error';
        // Rumah baru hanya bisa disimpan setelah lokasinya terbaca.
        if (state !== 'fixed') submit.disabled = state !== 'ok';
    };

    const readLocation = () => {
        const token = ++reading;
        coords.forEach((input) => { input.value = ''; });
        if (!('geolocation' in navigator)) {
            setGeo('error', 'Browser ini tidak bisa membaca lokasi. Buka lewat Chrome atau Safari terbaru.');
            return;
        }
        setGeo('wait', 'Membaca lokasimu...');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                if (token !== reading) return;
                coords[0].value = pos.coords.latitude.toFixed(7);
                coords[1].value = pos.coords.longitude.toFixed(7);
                coords[2].value = Math.round(pos.coords.accuracy);
                setGeo('ok', `Lokasi terbaca, akurasi ${Math.round(pos.coords.accuracy)} m`);
            },
            (err) => {
                if (token !== reading) return;
                setGeo('error', err.code === err.PERMISSION_DENIED
                    ? 'Izin lokasi ditolak. Izinkan lokasi untuk situs ini, lalu coba lagi.'
                    : 'Lokasi belum terbaca. Pindah ke tempat terbuka, lalu coba lagi.');
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 5000 },
        );
    };
    geoRetry.addEventListener('click', readLocation);

    // Pilihan cepat tanggal visit kembali, dihitung dari hari kunjungan (batas min isian tanggal).
    const revisit = form.querySelector('[data-house-revisit]');
    form.querySelectorAll('[data-house-revisit-days]').forEach((chip) =>
        chip.addEventListener('click', () => {
            const [y, m, d] = revisit.min.split('-').map(Number);
            const date = new Date(Date.UTC(y, m - 1, d + Number(chip.dataset.houseRevisitDays)));
            revisit.value = date.toISOString().slice(0, 10);
        }),
    );

    document.querySelectorAll('[data-house-open]').forEach((btn) =>
        btn.addEventListener('click', () => {
            form.reset();
            form.action = btn.dataset.houseAction;
            title.textContent = btn.dataset.houseTitle;
            const editing = Boolean(btn.dataset.houseDelete);
            method.disabled = !editing;
            submit.textContent = editing ? 'Simpan perubahan' : (btn.dataset.houseLabel || 'Simpan rumah');
            remove.hidden = !editing;
            remove.dataset.confirmAction = btn.dataset.houseDelete || '';
            remove.dataset.confirmTitle = `Hapus ${btn.dataset.houseTitle}?`;

            coords.forEach((input) => { input.disabled = editing; });
            if (editing) {
                reading++;
                submit.disabled = false;
                setGeo('fixed', 'Lokasi rumah tetap di titik saat pertama dicatat.');
            } else {
                readLocation();
            }

            const fields = JSON.parse(btn.dataset.houseFields || '{}');
            Object.entries(fields).forEach(([name, value]) => {
                if (value === null) return;
                form.querySelectorAll(`[name="${name}"]`).forEach((input) => {
                    if (input.type === 'radio') input.checked = input.value === value;
                    else input.value = value;
                });
            });
            sync();
        }),
    );
}
