<x-layouts.app title="Stasiun" breadcrumb="Pengaturan & Kelola">
    <x-slot:actions>
        <a href="{{ route('stations.create') }}" class="ui-btn ui-btn-primary">Tambah stasiun</a>
    </x-slot:actions>

    <section class="ui-card">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 class="ui-card-title">{{ number_format($stations->total(), 0, ',', '.') }} stasiun</h2>
                <p class="ui-card-sub">Kolom Sales dihitung dari isian Stasiun di akun</p>
            </div>
            <div class="flex items-center gap-1.5 w-full sm:w-auto">
                <label for="q" class="sr-only">Cari stasiun</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input sm:w-56" placeholder="Cari stasiun atau kota">
                <button type="submit" class="ui-btn">Cari</button>
            </div>
        </form>

        @if ($stations->isEmpty() && ! \App\Support\ColumnFilter::active())
            <div class="ui-card-body text-[11.5px] text-slate-muted">
                @if ($search !== '')
                    Tidak ada stasiun yang cocok dengan "{{ $search }}".
                @else
                    Belum ada stasiun. Tambah satu per satu, atau <a href="{{ route('import.index', ['target' => 'stations']) }}" class="font-semibold text-sky-action-deep hover:text-sky-action">impor dari sheet STASIUN</a>.
                @endif
            </div>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr><th data-filter="nama">Stasiun</th><th data-filter="kota">Kota</th><th data-filter="id">ID</th><th class="num">Sales</th><th>Diubah</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $stations, 'colspan' => 6])
                        @foreach ($stations as $station)
                            <tr>
                                <td class="font-semibold text-ink">{{ $station->nama }}</td>
                                <td>{{ $station->kota }}</td>
                                <td><span class="mono">{{ $station->legacy_id ?? '-' }}</span></td>
                                <td class="num">{{ $salesPerStation[$station->nama] ?? 0 }}</td>
                                <td class="tabular whitespace-nowrap">{{ $station->updated_at?->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <a href="{{ route('stations.edit', $station) }}" class="ui-btn">Ubah</a>
                                    <button type="button" class="ui-btn ui-btn-danger"
                                            data-confirm-action="{{ route('stations.destroy', $station) }}"
                                            data-confirm-title="Hapus stasiun {{ $station->nama }}?"
                                            data-confirm="Akun yang tercatat di stasiun ini tidak ikut terhapus, tetapi stasiunnya hilang dari pilihan form."
                                            data-confirm-ok="Hapus stasiun">Hapus</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $stations->links() }}
        @endif
    </section>
</x-layouts.app>
