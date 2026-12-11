{{--
    Kartu "Install aplikasi" (PWA), dipakai di halaman login (layar HP) dan halaman sales.
    Tampil selama STARLITE masih dibuka lewat browser. Kalau browser menawarkan pasang otomatis, tombolnya langsung memasang
    dan ikonnya muncul di layar utama; kalau tidak, tombolnya membuka langkah manual sesuai HP-nya (diatur pwa.js).
--}}
<section class="ui-card" aria-labelledby="pwaTitle" data-pwa-card hidden>
    <div class="flex items-center gap-3 px-3 py-2.5">
        <img src="{{ asset('icons/icon-192.png') }}" alt="" width="40" height="40" class="size-10 shrink-0 rounded-lg border border-slate-edge">
        <div class="min-w-0 flex-1">
            <h2 id="pwaTitle" class="ui-card-title">Pasang aplikasi STARLITE</h2>
            <p class="ui-card-sub">Buka langsung dari layar utama HP, tanpa mengetik alamat.</p>
        </div>
    </div>
    <div class="flex gap-2 border-t border-slate-divider px-3 py-2.5">
        <button type="button" class="ui-btn ui-btn-primary h-11! flex-1 text-[13px]!" data-pwa-install>
            <i class="fa-solid fa-download" aria-hidden="true"></i> Install aplikasi
        </button>
        <button type="button" class="ui-btn h-11!" data-pwa-later>Nanti</button>
    </div>
</section>

{{-- Langkah manual, dipakai saat browser tidak bisa memasang otomatis. --}}
<dialog id="pwaHelpDialog" class="ui-dialog m-auto! text-left" aria-labelledby="pwaHelpTitle">
    <div class="ui-sheet-head">
        <div class="min-w-0">
            <h2 id="pwaHelpTitle" class="ui-card-title">Pasang STARLITE di HP</h2>
        </div>
        <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
    </div>
    <div class="ui-card-body text-[12.5px]">
        <div class="ui-note ui-note-telat mb-2.5" data-pwa-help="insecure" hidden>
            <p>Alamat ini belum <strong>https</strong>, jadi HP hanya bisa membuat pintasan yang tetap terbuka di dalam browser. Minta Admin memasang https dulu.</p>
        </div>
        <ol class="list-decimal space-y-2 pl-5" data-pwa-help="android" hidden>
            <li>Buka alamat STARLITE di <strong>Chrome</strong> (bukan dari dalam WhatsApp).</li>
            <li>Tekan menu <strong>titik tiga</strong> di kanan atas.</li>
            <li>Pilih <strong>Install aplikasi</strong> atau <strong>Tambahkan ke Layar utama</strong>.</li>
            <li>Buka STARLITE dari ikon di layar utama, lalu izinkan akses lokasi.</li>
        </ol>
        <ol class="list-decimal space-y-2 pl-5" data-pwa-help="ios" hidden>
            <li>Buka alamat STARLITE di <strong>Safari</strong>.</li>
            <li>Tekan tombol <strong>Bagikan</strong> (kotak dengan panah ke atas).</li>
            <li>Pilih <strong>Tambahkan ke Layar Utama</strong>, lalu tekan <strong>Tambah</strong>.</li>
            <li>Buka STARLITE dari ikon itu, lalu izinkan akses lokasi.</li>
        </ol>
    </div>
</dialog>
