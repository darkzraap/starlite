{{--
    Kartu "Install aplikasi" (PWA), dipakai di halaman login (layar HP) dan halaman sales. Hanya tampil kalau belum terpasang.
    Android: tombolnya langsung memasang. iPhone: diarahkan ke Add to Home Screen. Diatur pwa.js.
--}}
<section class="ui-card" aria-labelledby="pwaTitle" data-pwa-card hidden>
    <div class="flex items-center gap-3 px-3 py-2.5">
        <img src="{{ asset('icons/icon-192.png') }}" alt="" width="40" height="40" class="size-10 shrink-0 rounded-lg border border-slate-edge">
        <div class="min-w-0 flex-1">
            <h2 id="pwaTitle" class="ui-card-title">Pasang Starlite DADS Attendance</h2>
            <p class="ui-card-sub">Buka langsung dari layar utama HP, tanpa mengetik alamat.</p>
        </div>
    </div>
    <p class="border-t border-slate-divider px-3 py-2 text-[12px]" data-pwa-ios hidden>
        Di iPhone: tekan <strong>Bagikan</strong> di Safari, lalu <strong>Tambahkan ke Layar Utama</strong> (Add to Home Screen).
    </p>
    <div class="flex gap-2 border-t border-slate-divider px-3 py-2.5">
        <button type="button" class="ui-btn ui-btn-primary h-11! flex-1 text-[13px]!" data-pwa-install>
            <i class="fa-solid fa-download" aria-hidden="true"></i> Install aplikasi
        </button>
        <button type="button" class="ui-btn h-11!" data-pwa-later>Nanti</button>
    </div>
</section>

{{-- Langkah Add to Home Screen untuk iPhone. --}}
<dialog id="pwaHelpDialog" class="ui-dialog m-auto! text-left" aria-labelledby="pwaHelpTitle">
    <div class="ui-sheet-head">
        <div class="min-w-0">
            <h2 id="pwaHelpTitle" class="ui-card-title">Pasang STARLITE di HP</h2>
        </div>
        <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
    </div>
    <div class="ui-card-body text-[12.5px]">
        <ol class="list-decimal space-y-2 pl-5">
            <li>Buka alamat STARLITE di <strong>Safari</strong>.</li>
            <li>Tekan tombol <strong>Bagikan</strong> (kotak dengan panah ke atas).</li>
            <li>Pilih <strong>Tambahkan ke Layar Utama</strong>, lalu tekan <strong>Tambah</strong>.</li>
            <li>Buka STARLITE dari ikon itu, lalu izinkan akses lokasi.</li>
        </ol>
    </div>
</dialog>
