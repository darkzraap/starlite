// Pop up Detail sales di Attendance Harian. Isinya dimuat dari server saat tombol Detail ditekan,
// jadi tabel harian tidak ikut membawa ringkasan semua sales.
const dialog = document.getElementById('salesSummary');
const body = dialog.querySelector('[data-summary-body]');
let request = 0;

const message = (title, text, retry) => {
    const head = document.createElement('div');
    head.className = 'ui-sheet-head';
    const titleBox = document.createElement('div');
    titleBox.className = 'min-w-0';
    const h2 = Object.assign(document.createElement('h2'), { id: 'salesSummaryTitle', className: 'ui-card-title', textContent: title });
    titleBox.append(h2);
    const close = Object.assign(document.createElement('button'), { type: 'button', className: 'ui-btn ui-btn-touch', textContent: 'Tutup' });
    close.dataset.summaryClose = '';
    head.append(titleBox, close);

    const note = document.createElement('div');
    note.className = 'ui-card-body flex items-center gap-2 text-[11.5px] text-slate-muted';
    note.append(Object.assign(document.createElement('p'), { textContent: text }));
    if (retry) {
        const again = Object.assign(document.createElement('button'), { type: 'button', className: 'ui-btn ui-btn-touch', textContent: 'Coba lagi' });
        again.addEventListener('click', retry);
        note.append(again);
    }
    body.replaceChildren(head, note);
};

async function load(btn) {
    const token = ++request;
    message(btn.dataset.summaryName, 'Memuat ringkasan...');
    if (!dialog.open) dialog.showModal();
    try {
        const res = await fetch(btn.dataset.summaryUrl, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
        // Sesi login habis: server mengalihkan ke halaman masuk, jadi muat ulang halamannya.
        if (res.redirected) {
            location.reload();
            return;
        }
        if (!res.ok) throw new Error(String(res.status));
        const html = await res.text();
        if (token === request) body.innerHTML = html;
    } catch {
        if (token === request) message(btn.dataset.summaryName, 'Ringkasan belum bisa dimuat. Periksa koneksi lalu coba lagi.', () => load(btn));
    }
}

document.querySelectorAll('[data-summary-url]').forEach((btn) => btn.addEventListener('click', () => load(btn)));
dialog.addEventListener('click', (e) => {
    if (e.target.closest('[data-summary-close]')) dialog.close();
});
