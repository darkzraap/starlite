// Ubah langsung di tabel ODP satu stasiun: Ubah mengganti sel jadi isian, Simpan mengirim ke server.
// Aturan isian diperiksa di server (sama dengan impor Excel); setelah tersimpan halaman dimuat ulang
// supaya angka ringkasan dan baris lain di ODP yang sama ikut terbarui.

const table = document.querySelector('[data-odp-table]');
const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const statuses = JSON.parse(table.dataset.statuses || '[]');

// Urutan sama dengan kolom tabel. width: lebar isian supaya tabel tidak melompat terlalu jauh.
const FIELDS = {
    kode: { label: 'Kode ODP', width: 'w-28', mono: true },
    odc: { label: 'ODC', width: 'w-24', mono: true },
    port: { label: 'Port', width: 'w-14', type: 'number' },
    status_port: { label: 'Status Port', width: 'w-28', options: statuses },
    id_pelanggan: { label: 'ID Pelanggan', width: 'w-32', mono: true },
    sn_ont: { label: 'SN ONT', width: 'w-32', mono: true },
    remark: { label: 'Remark', width: 'w-40' },
    status_odp: { label: 'Status ODP', width: 'w-28' },
    kota: { label: 'Kota/Kabupaten', width: 'w-32' },
    kecamatan: { label: 'Kecamatan', width: 'w-28' },
    kelurahan: { label: 'Kelurahan', width: 'w-28' },
    latitude: { label: 'Latitude', width: 'w-28', mono: true, inputmode: 'decimal' },
    longitude: { label: 'Longitude', width: 'w-28', mono: true, inputmode: 'decimal' },
    keterangan: { label: 'Keterangan ODP', width: 'w-40' },
    link_maps: { label: 'Link Maps', width: 'w-48' },
};

let current = null;

function control(field, value) {
    const spec = FIELDS[field];
    let el;
    if (spec.options) {
        el = document.createElement('select');
        el.append(new Option('Pilih', ''));
        spec.options.forEach((o) => el.append(new Option(o, o)));
    } else {
        el = document.createElement('input');
        el.type = spec.type ?? 'text';
        if (spec.type === 'number') Object.assign(el, { min: 1, max: 8, step: 1 });
        if (spec.inputmode) el.inputMode = spec.inputmode;
    }
    el.value = value ?? '';
    el.name = field;
    el.className = `ui-input ui-cell-input ${spec.width}${spec.mono ? ' font-mono' : ''}`;
    el.setAttribute('aria-label', spec.label);
    return el;
}

function button(label, className, onClick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = className;
    b.textContent = label;
    b.addEventListener('click', onClick);
    return b;
}

function showErrors(row, messages) {
    row.nextElementSibling?.matches('.ui-row-errors') && row.nextElementSibling.remove();
    if (!messages.length) return;
    const tr = document.createElement('tr');
    tr.className = 'ui-row-errors';
    const td = document.createElement('td');
    td.colSpan = row.cells.length;
    td.setAttribute('role', 'alert');
    td.textContent = messages.join(' · ');
    tr.append(td);
    row.after(tr);
}

function edit(row, { url, method, values }) {
    current?.cancel();

    const original = row.innerHTML;
    const actions = row.querySelector('[data-odp-actions]');
    row.classList.add('ui-row-editing');
    row.querySelectorAll('[data-field]').forEach((td) => td.replaceChildren(control(td.dataset.field, values[td.dataset.field])));

    const save = button('Simpan', 'ui-btn ui-btn-primary', () => submit());
    const cancelBtn = button('Batal', 'ui-btn', () => cancel());
    actions.replaceChildren(save, cancelBtn);
    actions.classList.add('space-x-1');

    function cancel() {
        showErrors(row, []);
        if (method === 'POST') {
            row.remove();
            table.querySelector('[data-odp-empty]')?.removeAttribute('hidden');
        } else {
            row.innerHTML = original;
            row.classList.remove('ui-row-editing');
            bind(row);
        }
        current = null;
    }

    async function submit() {
        const payload = {};
        row.querySelectorAll('[data-field] [name]').forEach((el) => (payload[el.name] = el.value));
        save.disabled = cancelBtn.disabled = true;
        save.textContent = 'Menyimpan...';
        try {
            const res = await fetch(url, {
                method,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ values: payload }),
            });
            if (res.ok) {
                document.getElementById('pageLoading')?.showModal();
                location.reload();
                return;
            }
            const data = await res.json().catch(() => ({}));
            showErrors(row, data.errors ?? [res.status === 419 ? 'Sesi sudah habis. Muat ulang halaman lalu coba lagi.' : `Gagal menyimpan (kode ${res.status}).`]);
        } catch {
            showErrors(row, ['Tidak terhubung ke server. Periksa koneksi lalu coba lagi.']);
        }
        save.disabled = cancelBtn.disabled = false;
        save.textContent = 'Simpan';
    }

    row.addEventListener('keydown', function onKey(e) {
        if (!row.classList.contains('ui-row-editing')) return row.removeEventListener('keydown', onKey);
        if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); submit(); }
        if (e.key === 'Escape') { e.preventDefault(); cancel(); }
    });

    current = { cancel };
    row.querySelector('[data-field] [name]')?.focus();
}

function bind(row) {
    row.querySelector('[data-odp-edit]')?.addEventListener('click', () =>
        edit(row, { url: row.dataset.updateUrl, method: 'PATCH', values: JSON.parse(row.dataset.values) }),
    );
    // Tombol Hapus memakai dialog konfirmasi bersama; setelah Batal, baris dibangun ulang jadi perlu dipasang lagi.
    const del = row.querySelector('[data-confirm]');
    if (del && !confirmBound.has(del)) {
        confirmBound.add(del);
        del.addEventListener('click', () => {
            const dialog = document.getElementById('confirmDialog');
            if (!dialog || dialog.open) return;
            dialog.querySelector('[data-confirm-title]').textContent = del.dataset.confirmTitle;
            dialog.querySelector('[data-confirm-body]').textContent = del.dataset.confirm;
            const ok = dialog.querySelector('[data-confirm-ok]');
            ok.textContent = 'Hapus';
            ok.classList.add('ui-btn-danger-solid');
            ok.classList.remove('ui-btn-primary');
            const method = dialog.querySelector('input[name="_method"]');
            if (method) method.disabled = false;
            dialog.querySelector('form').action = del.dataset.confirmAction;
            dialog.showModal();
        });
    }
}

// Tombol Hapus dari halaman awal sudah dipasang oleh app.js.
const confirmBound = new WeakSet(table.querySelectorAll('[data-odp-row] [data-confirm]'));
table.querySelectorAll('[data-odp-row]').forEach(bind);

document.querySelector('[data-odp-add]')?.addEventListener('click', () => {
    const body = table.tBodies[0];
    const tr = document.createElement('tr');
    const no = document.createElement('td');
    no.className = 'num text-slate-muted';
    no.textContent = 'Baru';
    const actions = document.createElement('td');
    actions.className = 'ui-col-end whitespace-nowrap';
    actions.dataset.odpActions = '';
    tr.append(no);
    Object.keys(FIELDS).forEach((field) => {
        const td = document.createElement('td');
        td.dataset.field = field;
        tr.append(td);
    });
    tr.append(actions);
    table.querySelector('[data-odp-empty]')?.setAttribute('hidden', '');
    body.prepend(tr);
    tr.scrollIntoView({ block: 'nearest' });
    edit(tr, { url: table.dataset.storeUrl, method: 'POST', values: {} });
});
