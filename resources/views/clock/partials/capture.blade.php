{{-- Foto (bawaan: selfie kamera depan; evidence ODP: kamera belakang) dan lokasi GPS. Tombol kirim aktif setelah keduanya siap. --}}
@php
    $photoLabel = $photoLabel ?? 'Foto selfie';
    $camera = $camera ?? 'user';
@endphp
<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <span class="ui-label">{{ $photoLabel }}</span>
        <label class="relative flex aspect-[3/4] max-h-64 w-full cursor-pointer flex-col items-center justify-center gap-1.5 overflow-hidden rounded-lg border border-dashed border-slate-edge-strong bg-page-ground text-center text-[11.5px] text-slate-muted hover:border-sky-action hover:text-sky-action-deep focus-within:border-sky-action">
            <img data-photo-preview alt="Pratinjau {{ strtolower($photoLabel) }}" class="absolute inset-0 hidden size-full object-cover" width="300" height="400">
            <i class="fa-solid fa-camera text-[18px]" aria-hidden="true" data-photo-empty></i>
            <span data-photo-empty>Ketuk untuk ambil foto</span>
            <input type="file" name="foto" accept="image/*" capture="{{ $camera }}" class="sr-only" data-photo-input required>
        </label>
        <button type="button" class="ui-btn mt-1.5 hidden w-full" data-photo-retake>Ambil ulang foto</button>
        @include('partials.field-error', ['name' => 'foto'])
    </div>
    <div>
        <span class="ui-label">Lokasi GPS</span>
        <input type="hidden" name="lat" value="" data-lat>
        <input type="hidden" name="lng" value="" data-lng>
        <div class="rounded-lg border border-slate-edge p-2.5 text-[11.5px]" data-geo-box aria-live="polite">
            <p class="font-semibold text-slate-body" data-geo-status>Membaca lokasi...</p>
            <p class="mt-0.5 font-mono text-[11px] text-slate-muted" data-geo-detail></p>
            <button type="button" class="ui-btn ui-btn-touch mt-2 hidden w-full" data-geo-retry>Coba baca lokasi lagi</button>
        </div>
        @include('partials.field-error', ['name' => 'lat'])
        <p class="ui-help">Pastikan GPS HP aktif dan browser diizinkan membaca lokasi.</p>
    </div>
</div>
