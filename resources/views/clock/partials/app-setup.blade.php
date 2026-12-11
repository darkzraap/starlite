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

@include('partials.pwa-install')
