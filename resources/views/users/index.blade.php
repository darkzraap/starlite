<x-layouts.app title="Akun" breadcrumb="Pengaturan & Kelola">
    <x-slot:actions>
        <button type="button" class="ui-btn max-sm:hidden" data-confirm="Akun login dibuat untuk setiap nama PIC di kolom PIC sales yang belum punya akun. Password acak ditampilkan sekali." data-confirm-title="Buat akun PIC otomatis?" data-confirm-ok="Buat akun" data-confirm-action="{{ route('users.pic-accounts') }}" data-confirm-method="POST">Akun PIC otomatis</button>
        <a href="{{ route('users.create') }}" class="ui-btn ui-btn-primary">Tambah akun</a>
    </x-slot:actions>

    @if (session('pic_created'))
        @php $creds = session('pic_created'); @endphp
        <div class="ui-note ui-note-telat space-y-1.5" role="status">
            <p class="font-semibold">Catat sekarang: password hanya tampil sekali.</p>
            <table class="text-[11.5px] tabular-nums">
                <thead><tr class="text-left text-slate-muted"><th class="pr-4 font-semibold">Nama</th><th class="pr-4 font-semibold">Username</th><th class="font-semibold">Password</th></tr></thead>
                <tbody>@foreach ($creds as $c)<tr><td class="pr-4">{{ $c['nama'] }}</td><td class="pr-4 mono">{{ $c['username'] }}</td><td class="mono">{{ $c['password'] }}</td></tr>@endforeach</tbody>
            </table>
            <button type="button" class="ui-btn" data-copy="{{ collect($creds)->map(fn ($c) => "{$c['nama']}: {$c['username']} / {$c['password']}")->implode("\n") }}">Salin semua</button>
        </div>
    @endif

    <section class="ui-card">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('users.index', array_filter(['q' => $search])) }}" class="ui-pill {{ $role ? '' : 'ui-pill-active' }}">Semua</a>
                @foreach (\App\Support\Roles::ALL as $r)
                    <a href="{{ route('users.index', array_filter(['q' => $search, 'role' => $r])) }}" class="ui-pill {{ $role === $r ? 'ui-pill-active' : '' }}">{{ $r }}</a>
                @endforeach
            </div>
            <div class="flex items-center gap-1.5 w-full sm:w-auto">
                @if ($role)<input type="hidden" name="role" value="{{ $role }}">@endif
                <label for="q" class="sr-only">Cari akun</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input sm:w-64" placeholder="Cari nama, username, stasiun, PIC">
                <button type="submit" class="ui-btn">Cari</button>
            </div>
        </form>

        @if ($users->isEmpty() && ! \App\Support\ColumnFilter::active())
            <div class="ui-card-body text-[11.5px] text-slate-muted">
                @if ($search !== '' || $role)
                    Tidak ada akun yang cocok dengan filter ini.
                @else
                    Belum ada akun. Tambah satu per satu, atau <a href="{{ route('import.index', ['target' => 'users']) }}" class="font-semibold text-sky-action-deep hover:text-sky-action">impor dari sheet USERS</a>.
                @endif
            </div>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="nama">Nama</th><th data-filter="username">Username</th><th data-filter="role">Role</th><th data-filter="status">Status</th>
                            <th data-filter="stasiun">Stasiun</th><th data-filter="provinsi">Provinsi</th><th data-filter="pic">PIC</th><th class="num">Absensi</th><th><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $users, 'colspan' => 9])
                        @foreach ($users as $user)
                            @php $roleName = $user->roles->first()?->name; @endphp
                            <tr>
                                <td class="font-semibold text-ink whitespace-nowrap">{{ $user->name }}</td>
                                <td>
                                    <span class="mono">{{ $user->username }}</span>
                                    @if ($user->email)<span class="block text-[10.5px] text-slate-muted">{{ $user->email }}</span>@endif
                                </td>
                                <td>
                                    @if ($roleName)
                                        <span class="ui-badge {{ in_array($roleName, ['Admin', 'Super Admin'], true) ? 'ui-badge-sky' : '' }}">{{ $roleName }}</span>
                                    @else
                                        <span class="ui-badge ui-badge-telat">Tanpa role</span>
                                    @endif
                                </td>
                                <td>{{ $user->status ?? '-' }}</td>
                                <td>{{ $user->stasiun ?? '-' }}</td>
                                <td>{{ $user->provinsi ?? '-' }}</td>
                                <td>{{ $user->pic ?: '-' }}</td>
                                <td class="num">{{ number_format($user->attendances_count, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($roleName === 'Super Admin')
                                        <span class="text-[10.5px] text-slate-muted">Diatur lewat .env</span>
                                    @else
                                    <a href="{{ route('users.edit', $user) }}" class="ui-btn">Ubah</a>
                                    <button type="button" class="ui-btn" data-confirm-action="{{ route('users.reset-password', $user) }}" data-confirm-method="POST" data-confirm-title="Reset password {{ $user->name }}?" data-confirm="Password lama diganti password acak baru yang tampil sekali di halaman ini." data-confirm-ok="Reset password">Reset password</button>
                                    @unless ($user->is(auth()->user()))
                                        <button type="button" class="ui-btn ui-btn-danger"
                                                data-confirm-action="{{ route('users.destroy', $user) }}"
                                                data-confirm-title="Hapus akun {{ $user->name }}?"
                                                data-confirm="Akun dihapus bersama {{ number_format($user->attendances_count, 0, ',', '.') }} baris absensi, foto, jejak GPS, dan pengajuan izinnya.{{ $roleName === 'PIC' ? ' Izin sales yang pernah diproses tetap tersimpan.' : '' }} Tindakan ini tidak bisa dibatalkan."
                                                data-confirm-password
                                                data-confirm-ok="Hapus akun">Hapus</button>
                                    @endunless
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        @endif
    </section>
</x-layouts.app>
