<x-layouts.app title="Jam Kerja" breadcrumb="Pengaturan & Kelola">
    <form method="POST" action="{{ route('settings.update') }}" class="ui-card max-w-xl" novalidate>
        @csrf
        @method('PUT')
        <div class="ui-card-head">
            <div>
                <h2 class="ui-card-title">Aturan jam clock-in dan clock-out</h2>
                <p class="ui-card-sub">Jam lokal sesuai provinsi sales (WIB, WITA, WIT)</p>
            </div>
        </div>
        <div class="ui-card-body grid gap-3 sm:grid-cols-2">
            <div>
                <label for="max_clock_in" class="ui-label">Batas clock-in</label>
                <input id="max_clock_in" name="max_clock_in" type="time" class="ui-input tabular" value="{{ old('max_clock_in', $maxClockIn) }}" required @error('max_clock_in') aria-invalid="true" @enderror>
                @include('partials.field-error', ['name' => 'max_clock_in'])
                <p class="ui-help">Clock-in setelah jam ini tercatat terlambat.</p>
            </div>
            <div>
                <label for="min_clock_out" class="ui-label">Minimal clock-out</label>
                <input id="min_clock_out" name="min_clock_out" type="time" class="ui-input tabular" value="{{ old('min_clock_out', $minClockOut) }}" required @error('min_clock_out') aria-invalid="true" @enderror>
                @include('partials.field-error', ['name' => 'min_clock_out'])
                <p class="ui-help">Sales belum bisa clock-out sebelum jam ini.</p>
            </div>
            <div>
                <label for="odp_radius" class="ui-label">Jarak maksimal evidence ODP (meter)</label>
                <input id="odp_radius" name="odp_radius" type="number" inputmode="numeric" min="10" max="1000" class="ui-input tabular" value="{{ old('odp_radius', $odpRadius) }}" required @error('odp_radius') aria-invalid="true" @enderror>
                @include('partials.field-error', ['name' => 'odp_radius'])
                <p class="ui-help">Evidence ditolak bila posisi sales lebih jauh dari ini ke titik ODP.</p>
            </div>
        </div>
        <div class="px-3 pb-3 flex justify-end">
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Simpan jam kerja</button>
        </div>
    </form>
</x-layouts.app>
