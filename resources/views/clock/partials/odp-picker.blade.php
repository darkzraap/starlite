{{--
    Peta pilihan ODP. Sales mengetuk titik ODP (boleh lebih dari satu); pilihan dikirim sebagai odp_ids[].
    $stationsFrom: nama checkbox stasiun di form yang sama (peta mengikuti centangnya), atau
    $stations: daftar stasiun tetap. $exclude: kode ODP yang sudah ada di daftar kunjungan.
--}}
@php $pickerId = $pickerId ?? 'odpPicker'; @endphp
<fieldset data-odp-picker data-url="{{ route('clock.odps') }}"
          @isset($stationsFrom) data-stations-from="{{ $stationsFrom }}" @else data-stations='@json($stations ?? [])' @endisset
          data-selected='@json(array_map('intval', $selected ?? []))' data-exclude='@json($exclude ?? [])' data-required="{{ ($required ?? false) ? '1' : '' }}">
    <legend class="ui-label">{{ $legend }}</legend>
    <p class="ui-help mt-0! mb-1.5">Ketuk titik ODP di peta untuk memilih, ketuk lagi untuk batal. Bisa lebih dari satu. Titik pudar sudah dipilih sales lain hari ini.</p>

    <div class="relative mb-1.5">
        <label for="{{ $pickerId }}Find" class="sr-only">Cari kode ODP</label>
        <input id="{{ $pickerId }}Find" type="search" class="ui-input mono max-md:h-11 max-md:text-[14px]" placeholder="Cari kode ODP" autocomplete="off" enterkeyhint="search" data-odp-find>
        <ul class="mt-1 max-h-40 overflow-y-auto rounded-md border border-slate-edge bg-surface" role="listbox" aria-label="Hasil pencarian ODP" data-odp-find-list hidden></ul>
    </div>

    {{-- Filter status port, aturan sama dengan ODP Maps. Tanpa name, jadi tidak ikut terkirim bersama form. --}}
    <div class="mb-1.5">
        <p class="mb-1 text-[10.5px] text-slate-muted">Tampilkan port berstatus yang dicentang. Angka: jumlah port.</p>
        <div class="grid grid-cols-2 gap-1.5">
            @foreach (['Terisi' => 'bg-map-terisi', 'Kosong' => 'bg-map-kosong', 'Isolir' => 'bg-map-isolir', 'Dismantle' => 'bg-map-dismantle'] as $name => $dot)
                <label class="ui-map-check">
                    <input type="checkbox" value="{{ $name }}" class="ui-check" checked data-odp-status-filter>
                    <i class="inline-block size-2.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></i>
                    <span class="min-w-0 flex-1 truncate">{{ $name }}</span>
                    <span class="font-normal text-slate-muted tabular-nums" data-odp-status-count="{{ $name }}">0</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="isolate z-0 h-64 w-full overflow-hidden rounded-md border border-slate-edge bg-page-ground" role="application" aria-label="Peta pilihan ODP" data-odp-pick-map></div>
    <p class="mt-1.5 text-[11px] text-slate-muted" role="status" data-odp-status>Memuat titik ODP...</p>

    <p class="mt-2 text-[11px] font-semibold text-ink">ODP dipilih <span class="tabular-nums" data-odp-count>0</span></p>
    <ul class="mt-1 flex flex-wrap gap-1" aria-label="ODP yang dipilih" data-odp-selected></ul>
    <div data-odp-inputs></div>
    @include('partials.field-error', ['name' => 'odp_ids'])
</fieldset>
