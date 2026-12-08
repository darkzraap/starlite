{{-- Pilihan stasiun (boleh lebih dari satu). Stasiun di akun sales ikut muncul walau belum ada di master stasiun. --}}
@php
    $options = $stations->map(fn ($s) => ['nama' => $s->nama, 'kota' => $s->kota]);
    foreach ($checked as $extra) {
        if (! $options->contains('nama', $extra)) {
            $options->prepend(['nama' => $extra, 'kota' => 'Dari akun']);
        }
    }
@endphp
<fieldset data-station-list>
    <legend class="ui-label">{{ $legend }}</legend>
    @if ($options->isEmpty())
        <p class="ui-help mt-0!">Belum ada data stasiun. Minta Admin mengisi master stasiun.</p>
    @else
        <p class="mb-1.5 text-[11px] text-slate-muted max-md:text-[12px]">Dipilih: <span class="font-semibold text-ink" data-station-picked>{{ $checked ? implode(', ', $checked) : 'belum ada' }}</span></p>
        {{-- Kotak cari hanya untuk daftar panjang. Tanpa name, jadi tidak ikut terkirim. --}}
        @if ($options->count() > 6)
            <label for="{{ $name }}Find" class="sr-only">Cari stasiun</label>
            <input id="{{ $name }}Find" type="search" class="ui-input mb-1.5 max-md:h-11 max-md:text-[14px]" placeholder="Cari stasiun atau kota" autocomplete="off" enterkeyhint="search" data-station-find>
        @endif
        <div class="max-h-44 overflow-y-auto rounded-md border border-slate-edge divide-y divide-slate-divider max-md:max-h-[min(360px,50dvh)]">
            @foreach ($options->groupBy('kota') as $kota => $group)
                <div data-station-group>
                    <p class="sticky top-0 z-[1] bg-page-ground px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[.04em] text-slate-muted max-md:px-3 max-md:py-1.5 max-md:text-[11px]">{{ $kota }}</p>
                    @foreach ($group as $option)
                        <label class="flex min-h-10 cursor-pointer items-center gap-2.5 px-2.5 text-[12px] text-slate-body hover:bg-page-ground has-checked:bg-sky-wash has-checked:font-semibold has-checked:text-ink max-md:min-h-12 max-md:gap-3 max-md:px-3 max-md:text-[14px]"
                               data-station-option="{{ mb_strtolower($option['nama'].' '.$kota) }}">
                            <input type="checkbox" name="{{ $name }}[]" value="{{ $option['nama'] }}" class="ui-check max-md:size-5" @checked(in_array($option['nama'], $checked, true))>
                            {{ $option['nama'] }}
                        </label>
                    @endforeach
                </div>
            @endforeach
            <p class="px-3 py-3 text-[12px] text-slate-muted" data-station-empty hidden>Tidak ada stasiun yang cocok.</p>
        </div>
    @endif
    @include('partials.field-error', ['name' => $name])
</fieldset>
