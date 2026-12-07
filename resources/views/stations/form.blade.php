@php $editing = $station->exists; @endphp
<x-layouts.app :title="$editing ? 'Ubah stasiun' : 'Tambah stasiun'" breadcrumb="Pengaturan & Kelola / Stasiun">
    <form method="POST" action="{{ $editing ? route('stations.update', $station) : route('stations.store') }}" class="ui-card max-w-xl" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="ui-card-head"><h2 class="ui-card-title">{{ $editing ? $station->nama : 'Stasiun baru' }}</h2></div>
        <div class="ui-card-body grid gap-3 sm:grid-cols-2">
            <div>
                <label for="nama" class="ui-label">Nama stasiun</label>
                <input id="nama" name="nama" class="ui-input" value="{{ old('nama', $station->nama) }}" required @error('nama') aria-invalid="true" aria-describedby="nama-error" @enderror>
                @include('partials.field-error', ['name' => 'nama'])
            </div>
            <div>
                <label for="kota" class="ui-label">Kota</label>
                <input id="kota" name="kota" class="ui-input" value="{{ old('kota', $station->kota) }}" required @error('kota') aria-invalid="true" aria-describedby="kota-error" @enderror>
                @include('partials.field-error', ['name' => 'kota'])
            </div>
        </div>
        <div class="px-3 pb-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('stations.index') }}" class="ui-btn ui-btn-touch">Batal</a>
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">{{ $editing ? 'Simpan perubahan' : 'Tambah stasiun' }}</button>
        </div>
    </form>
</x-layouts.app>
