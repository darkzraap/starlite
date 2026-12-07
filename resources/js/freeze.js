// Freeze kolom seperti di Excel: kolom yang dicentang menempel di kiri saat tabel digeser ke kanan.
// Pilihan disimpan per tabel di localStorage memakai nama kolom, jadi tetap benar walau urutan kolom berubah.

document.querySelectorAll('[data-freeze-panel]').forEach(setup);

function setup(panel) {
    const table = document.getElementById(panel.dataset.freezePanel);
    const toggle = document.querySelector(`[aria-controls="${panel.id}"]`);
    if (!table?.tHead || !toggle) return;

    const key = `starlite.freeze.${table.dataset.freeze}`;
    const headers = [...table.tHead.rows[0].cells];
    // Kolom aksi sudah menempel di kanan, jadi tidak ikut dipilih.
    const columns = headers
        .map((th, index) => ({ index, name: th.textContent.trim() }))
        .filter((c) => c.name && !headers[c.index].classList.contains('ui-col-end'));

    let pinned;
    try {
        pinned = new Set(JSON.parse(localStorage.getItem(key) || '[]'));
    } catch {
        pinned = new Set();
    }

    const list = panel.querySelector('[data-freeze-list]');
    const boxes = columns.map((c) => {
        const label = document.createElement('label');
        label.className = 'ui-freeze-item';
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.className = 'ui-check';
        box.checked = pinned.has(c.name);
        box.addEventListener('change', () => {
            box.checked ? pinned.add(c.name) : pinned.delete(c.name);
            save();
        });
        label.append(box, document.createTextNode(c.name));
        list.append(label);
        return box;
    });

    panel.querySelector('[data-freeze-clear]')?.addEventListener('click', () => {
        pinned.clear();
        boxes.forEach((box) => (box.checked = false));
        save();
    });

    function save() {
        localStorage.setItem(key, JSON.stringify([...pinned]));
        apply();
    }

    function apply() {
        table.querySelectorAll('.ui-col-pin').forEach((cell) => {
            cell.classList.remove('ui-col-pin', 'ui-col-pin-last');
            cell.style.left = '';
        });

        const active = columns.filter((c) => pinned.has(c.name));
        // Baris pesan error dan baris kosong memakai colspan, jadi hanya baris dengan jumlah sel penuh yang ikut.
        const rows = [...table.rows].filter((row) => row.cells.length === headers.length);
        let left = 0;
        active.forEach((c, i) => {
            const width = headers[c.index].getBoundingClientRect().width;
            rows.forEach((row) => {
                const cell = row.cells[c.index];
                cell.classList.add('ui-col-pin');
                cell.classList.toggle('ui-col-pin-last', i === active.length - 1);
                cell.style.left = `${left}px`;
            });
            left += width;
        });

        const count = toggle.querySelector('[data-freeze-count]');
        if (count) count.textContent = active.length ? String(active.length) : '';
        toggle.classList.toggle('ui-btn-on', active.length > 0);
    }

    // Lebar kolom berubah saat baris diubah langsung, saat jendela diubah ukurannya, atau saat baris baru ditambah.
    let frame = 0;
    const schedule = () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(apply);
    };
    new ResizeObserver(schedule).observe(table);
    new MutationObserver(schedule).observe(table.tBodies[0], { childList: true, subtree: true });

    function setOpen(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }
    toggle.addEventListener('click', () => setOpen(panel.hidden));
    document.addEventListener('click', (e) => {
        if (!panel.hidden && !panel.contains(e.target) && !toggle.contains(e.target)) setOpen(false);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !panel.hidden) {
            setOpen(false);
            toggle.focus();
        }
    });

    apply();
}
