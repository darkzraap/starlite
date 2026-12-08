@php
    $editing = $user->exists;
    $currentRole = old('role', $user->roleName());
    $isPicRole = $currentRole === \App\Support\Roles::PIC;
    $currentPic = old('pic', $user->pic);
    // PIC lama yang tidak cocok dengan akun PIC mana pun (mis. "Arya / David") tetap jadi pilihan supaya tidak hilang saat disimpan.
    $legacyPic = filled($currentPic) && ! in_array($currentPic, $picNames, true);
@endphp
<x-layouts.app :title="$editing ? 'Ubah akun' : 'Tambah akun'" breadcrumb="Pengaturan & Kelola / Akun">
    <form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="ui-card max-w-3xl" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="ui-card-head">
            <div>
                <h2 class="ui-card-title">{{ $editing ? $user->name : 'Akun baru' }}</h2>
                @if ($editing && $user->legacy_id)<p class="ui-card-sub">ID lama <span class="mono">{{ $user->legacy_id }}</span></p>@endif
            </div>
        </div>
        <div class="ui-card-body grid gap-3 sm:grid-cols-2">
            <div>
                <label for="name" class="ui-label">Nama</label>
                <input id="name" name="name" class="ui-input" value="{{ old('name', $user->name) }}" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                @include('partials.field-error', ['name' => 'name'])
            </div>
            <div>
                <label for="username" class="ui-label">Username</label>
                <input id="username" name="username" class="ui-input" value="{{ old('username', $user->username) }}" autocapitalize="none" spellcheck="false" required @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>
                @include('partials.field-error', ['name' => 'username'])
            </div>
            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="ui-label">Password</label>
                    <button type="button" class="text-[10.5px] font-semibold text-sky-action-deep hover:text-sky-action mb-[3px]" data-toggle-password="password" aria-pressed="false">Lihat</button>
                </div>
                <input id="password" name="password" type="password" class="ui-input" autocomplete="new-password" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @include('partials.field-error', ['name' => 'password'])
                @if ($editing)<p class="ui-help">Kosongkan kalau password tidak diganti.</p>@endif
            </div>
            <div>
                <label for="role" class="ui-label">Role</label>
                <select id="role" name="role" class="ui-input" data-role-select required @error('role') aria-invalid="true" @enderror>
                    <option value="">Pilih role</option>
                    @foreach (\App\Support\Roles::ALL as $r)
                        <option value="{{ $r }}" @selected($currentRole === $r)>{{ $r }}</option>
                    @endforeach
                </select>
                @include('partials.field-error', ['name' => 'role'])
            </div>
            <div>
                <label for="status" class="ui-label">Status kerja</label>
                <select id="status" name="status" class="ui-input">
                    <option value="">-</option>
                    @foreach (\App\Models\User::STATUSES as $s)
                        <option value="{{ $s }}" @selected(old('status', $user->status) === $s)>{{ $s }}</option>
                    @endforeach
                </select>
                @include('partials.field-error', ['name' => 'status'])
            </div>
            <div>
                <label for="tanggal_masuk" class="ui-label">Tanggal masuk</label>
                <input id="tanggal_masuk" name="tanggal_masuk" type="date" class="ui-input" value="{{ old('tanggal_masuk', $user->tanggal_masuk?->format('Y-m-d')) }}">
                @include('partials.field-error', ['name' => 'tanggal_masuk'])
                <p class="ui-help">Dipakai untuk menghitung target sales yang masuk di tengah bulan.</p>
            </div>
            <div>
                <label for="stasiun" class="ui-label">Stasiun</label>
                <input id="stasiun" name="stasiun" class="ui-input" list="stationList" value="{{ old('stasiun', $user->stasiun) }}">
                <datalist id="stationList">
                    @foreach ($stations as $s)<option value="{{ $s }}">@endforeach
                </datalist>
                @include('partials.field-error', ['name' => 'stasiun'])
            </div>
            <div>
                <label for="provinsi" class="ui-label">Provinsi</label>
                <input id="provinsi" name="provinsi" class="ui-input" value="{{ old('provinsi', $user->provinsi) }}">
                @include('partials.field-error', ['name' => 'provinsi'])
                <p class="ui-help">Menentukan zona waktu clock-in (WIB, WITA, WIT).</p>
            </div>
            {{-- Kolom PIC berganti arti sesuai role: PIC atasan (pilih akun PIC), atau nama PIC yang diwakili akun PIC. --}}
            <div class="sm:col-span-2" data-role-field="atasan" @if ($isPicRole) hidden @endif>
                <label for="pic" class="ui-label">PIC atasan</label>
                <select id="pic" name="pic" class="ui-input" @disabled($isPicRole) @error('pic') aria-invalid="true" @enderror>
                    <option value="">Tanpa PIC</option>
                    @if ($legacyPic)
                        <option value="{{ $currentPic }}" selected>{{ $currentPic }} (data lama)</option>
                    @endif
                    @foreach ($picNames as $name)
                        <option value="{{ $name }}" @selected($currentPic === $name)>{{ $name }}</option>
                    @endforeach
                </select>
                @include('partials.field-error', ['name' => 'pic'])
                <p class="ui-help">{{ $picNames ? 'Daftar berisi akun ber-role PIC.' : 'Belum ada akun ber-role PIC. Tambah akun dengan role PIC dulu.' }}</p>
            </div>
            <div class="sm:col-span-2" data-role-field="pic" @unless ($isPicRole) hidden @endunless>
                <label for="picName" class="ui-label">Nama PIC yang diwakili</label>
                <input id="picName" name="pic" class="ui-input" value="{{ $currentPic }}" @disabled(! $isPicRole) @error('pic') aria-invalid="true" @enderror>
                @include('partials.field-error', ['name' => 'pic'])
                <p class="ui-help">Kosongkan untuk memakai nama akun. Nama ini yang muncul di pilihan PIC atasan sales.</p>
            </div>
        </div>
        <div class="px-3 pb-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <a href="{{ route('users.index') }}" class="ui-btn ui-btn-touch">Batal</a>
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">{{ $editing ? 'Simpan perubahan' : 'Tambah akun' }}</button>
        </div>
    </form>
</x-layouts.app>
