<x-layouts.app title="Hak Akses" breadcrumb="Pengaturan & Kelola">
    <section class="ui-card">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 class="ui-card-title">Hak akses per akun</h2>
                <p class="ui-card-sub">Role memberi akses dasar. Di sini tiap akun bisa diberi akses tambahan. Akun Sales tidak diatur di sini.</p>
            </div>
            <div class="flex w-full items-center gap-1.5 sm:w-auto">
                <label for="q" class="sr-only">Cari akun</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input sm:w-60" placeholder="Cari nama, username, PIC">
                <button type="submit" class="ui-btn ui-btn-touch">Cari</button>
            </div>
        </form>

        @if ($users->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada akun yang cocok.</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr><th data-filter="nama">Nama</th><th data-filter="username">Username</th><th data-filter="role">Role</th><th class="num">Jumlah</th><th data-filter="akses">Akses tambahan</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $users, 'colspan' => 6])
                        @foreach ($users as $u)
                            @php $extra = $u->getDirectPermissions(); @endphp
                            <tr>
                                <td class="whitespace-nowrap font-semibold text-ink">{{ $u->name }}</td>
                                <td><span class="mono">{{ $u->username }}</span></td>
                                <td><span class="ui-badge {{ $u->roleName() === 'Admin' ? 'ui-badge-sky' : '' }}">{{ $u->roleName() ?? 'Tanpa role' }}</span></td>
                                <td class="num">{{ $extra->count() }}</td>
                                <td class="min-w-[220px]">{{ $extra->map(fn ($p) => \App\Support\Roles::GRANTABLE[$p->name][0] ?? $p->name)->implode(', ') ?: '-' }}</td>
                                <td class="whitespace-nowrap text-right"><a href="{{ route('access.edit', $u) }}" class="ui-btn">Atur akses</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        @endif
    </section>
</x-layouts.app>
