{{--
    Pasang aplikasi (PWA) dan status izin lokasi di halaman sales.
    Semua bagian tersembunyi sampai script memastikan bagian itu perlu tampil:
    kartu pasang hanya saat browser bisa memasang dan aplikasi belum terpasang,
    catatan lokasi hanya saat izin lokasi belum diberikan atau ditolak.
--}}
<div class="ui-note ui-note-belum" role="alert" data-geo-permission="denied" hidden>
    <i class="fa-solid fa-location-crosshairs mt-0.5" aria-hidden="true"></i>
    <div class="min-w-0 space-y-1">
        <p class="font-semibold">Izin lokasi ditolak. Clock-in, evidence ODP, dan catat rumah tidak bisa dikirim.</p>
        <p class="text-slate-body" data-geo-help="android">Android: buka <strong>Pengaturan</strong> HP, pilih <strong>Aplikasi</strong>, pilih <strong>STARLITE</strong> (atau <strong>Chrome</strong>), lalu <strong>Izin</strong>, <strong>Lokasi</strong>, pilih <strong>Izinkan</strong>. Pastikan juga GPS HP menyala.</p>
        <p class="text-slate-body" data-geo-help="ios" hidden>iPhone: buka <strong>Pengaturan</strong>, pilih <strong>Privasi &amp; Keamanan</strong>, <strong>Layanan Lokasi</strong>, lalu <strong>Situs Web Safari</strong>, pilih <strong>Saat Menggunakan App</strong>. Setelah itu tutup dan buka lagi STARLITE.</p>
        <button type="button" class="ui-btn ui-btn-touch" data-geo-recheck>Sudah, cek lagi</button>
    </div>
</div>
<div class="ui-note" role="status" data-geo-permission="prompt" hidden>
    <i class="fa-solid fa-location-dot mt-0.5 text-sky-action" aria-hidden="true"></i>
    <div class="min-w-0 flex-1 space-y-1.5">
        <p>STARLITE memakai lokasi saat clock-in, kirim evidence ODP, dan catat rumah. Izinkan sekarang supaya tidak terhambat di lapangan.</p>
        <button type="button" class="ui-btn ui-btn-primary h-11! w-full text-[13px]!" data-geo-ask>Izinkan akses lokasi</button>
    </div>
</div>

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

{{-- iPhone tidak punya tombol pasang otomatis: tampilkan langkahnya. --}}
<dialog id="pwaIosDialog" class="ui-dialog m-auto!" aria-labelledby="pwaIosTitle">
    <div class="ui-sheet-head">
        <div class="min-w-0">
            <h2 id="pwaIosTitle" class="ui-card-title">Pasang STARLITE di iPhone</h2>
            <p class="ui-card-sub">Buka halaman ini di Safari</p>
        </div>
        <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
    </div>
    <ol class="ui-card-body list-decimal space-y-2 pl-8 text-[12.5px]">
        <li>Tekan tombol <strong>Bagikan</strong> (kotak dengan panah ke atas) di bar bawah Safari.</li>
        <li>Gulir ke bawah, pilih <strong>Tambahkan ke Layar Utama</strong>.</li>
        <li>Tekan <strong>Tambah</strong>. Ikon STARLITE muncul di layar utama.</li>
        <li>Buka STARLITE dari ikon itu, lalu izinkan akses lokasi saat diminta.</li>
    </ol>
</dialog>
