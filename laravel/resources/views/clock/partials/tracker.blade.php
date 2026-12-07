{{-- Status pelacakan rute GPS. Dijalankan resources/js/tracker.js; clock-out dikunci selama GPS terputus. --}}
<section class="ui-card" data-gps-tracker data-url="{{ route('clock.gps') }}" data-absen="{{ $record->legacy_id }}" data-km="{{ (float) ($track?->total_jarak_km ?? 0) }}" data-count="{{ $track?->total_titik ?? 0 }}" aria-labelledby="gpsTitle" aria-live="polite">
    <div class="ui-card-head">
        <div class="flex min-w-0 items-center gap-2">
            <span class="size-2.5 shrink-0 rounded-full bg-hadir-green" data-gps-dot aria-hidden="true"></span>
            <div class="min-w-0">
                <h2 id="gpsTitle" class="ui-card-title" data-gps-title>GPS aktif dan tersambung</h2>
                <p class="ui-card-sub" data-gps-sub>Rute dicatat selama kamu bekerja.</p>
            </div>
        </div>
        <div class="flex shrink-0 gap-1.5">
            <span class="ui-badge ui-badge-sky tabular-nums" data-gps-km>0,00 km</span>
            <span class="ui-badge tabular-nums" data-gps-count>0 titik</span>
        </div>
    </div>
    <div class="ui-card-body space-y-2">
        <p class="ui-help mt-0!">Biarkan halaman ini terbuka dan GPS HP menyala. Jika koneksi GPS terputus, tombol clock-out dikunci sampai kamu menyambungkannya kembali.</p>
        <div class="ui-note ui-note-belum hidden" role="alert" data-gps-notice>
            <p>Koneksi GPS terputus. Tekan "Sambungkan GPS kembali" sebelum clock-out.</p>
        </div>
        <button type="button" class="ui-btn ui-btn-danger-solid ui-btn-touch hidden w-full" data-gps-reconnect>Sambungkan GPS kembali</button>
    </div>
</section>
