{{-- Pilihan stasiun (boleh lebih dari satu). Stasiun di akun sales ikut muncul walau belum ada di master stasiun. --}}
@php
    $options = $stations->map(fn ($s) => ['nama' => $s->nama, 'kota' => $s->kota]);
    foreach ($checked as $extra) {
        if (! $options->contains('nama', $extra)) {
            $options->prepend(['nama' => $extra, 'kota' => 'Dari akun']);
        }
    }
@endphp
<fieldset>
    <legend class="ui-label">{{ $legend }}</legend>
    @if ($options->isEmpty())
        <p class="ui-help mt-0!">Belum ada data stasiun. Minta Admin mengisi master stasiun.</p>
    @else
        <div class="max-h-44 overflow-y-auto rounded-md border border-slate-edge divide-y divide-slate-divider">
            @foreach ($options->groupBy('kota') as $kota => $group)
                <div>
                    <p class="sticky top-0 bg-page-ground px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[.04em] text-slate-muted">{{ $kota }}</p>
                    @foreach ($group as $option)
                        <label class="flex min-h-10 items-center gap-2.5 px-2.5 text-[12px] text-slate-body hover:bg-page-ground has-checked:bg-sky-wash has-checked:text-ink">
                            <input type="checkbox" name="{{ $name }}[]" value="{{ $option['nama'] }}" class="ui-check" @checked(in_array($option['nama'], $checked, true))>
                            {{ $option['nama'] }}
                        </label>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
    @include('partials.field-error', ['name' => $name])
</fieldset>
