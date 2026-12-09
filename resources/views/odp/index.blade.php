@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
@endphp
<x-layouts.app title="ODP Track" breadcrumb="Jaringan">
    @can('data.import')
        @if ($totals['all_stations'] > 0)
            <x-slot:actions>
                <a href="{{ route('odp.templates') }}" class="ui-btn" data-no-loading
                   title="Satu file Excel berisi semua stasiun, dengan kolom Stasiun. Sudah berisi port yang tersimpan.">Unduh template semua stasiun</a>
                @if ($totals['odp'] > 0)
                    <button type="button" class="ui-btn ui-btn-danger"
                            data-confirm="Semua {{ $fmt($totals['odp']) }} ODP dan {{ $fmt($totals['port']) }} port di {{ $fmt($totals['stations']) }} stasiun akan dihapus permanen. Riwayat kunjungan sales tetap tersimpan. Unduh template semua stasiun dulu kalau datanya masih perlu."
                            data-confirm-title="Hapus semua ODP di semua stasiun?" data-confirm-ok="Hapus semua"
                            data-confirm-action="{{ route('odp.destroy-everything') }}">Hapus semua ODP</button>
                @endif
            </x-slot:actions>
        @endif
    @endcan
    @php $unlocatedTotal = $totals['odp'] - $totals['located']; @endphp
    <section class="ui-card" aria-labelledby="summaryTitle">
        <div class="ui-card-head">
            <div>
                <h2 id="summaryTitle" class="ui-card-title">Total seluruh stasiun</h2>
                <p class="ui-card-sub">Urutannya sama dengan kolom tabel di bawah</p>
            </div>
        </div>
        {{-- gap-px di atas latar garis: garis pemisah tetap rapi walau kartu turun ke baris kedua. --}}
        <dl class="grid grid-cols-2 gap-px bg-slate-divider sm:grid-cols-5 [&>div]:bg-surface">
            <div class="ui-stat"><dt class="ui-stat-label">Stasiun berisi ODP</dt><dd class="ui-stat-value">{{ $fmt($totals['stations']) }}</dd><dd class="ui-stat-sub">dari {{ $fmt($totals['all_stations']) }} stasiun</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">ODC</dt><dd class="ui-stat-value">{{ $fmt($totals['odc']) }}</dd><dd class="ui-stat-sub">maks. {{ \App\Models\Odp::MAX_PER_ODC }} ODP per ODC</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">ODP</dt><dd class="ui-stat-value">{{ $fmt($totals['odp']) }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Ada koordinat</dt><dd class="ui-stat-value">{{ $fmt($totals['located']) }}</dd><dd class="ui-stat-sub">ODP dengan latitude dan longitude</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Tanpa koordinat</dt><dd class="ui-stat-value {{ $unlocatedTotal ? 'text-telat-amber' : '' }}">{{ $fmt($unlocatedTotal) }}</dd><dd class="ui-stat-sub">ODP perlu dilengkapi</dd></div>
            @foreach (\App\Models\OdpPort::STATUSES as $name)
                <div class="ui-stat"><dt class="ui-stat-label">{{ $name }}</dt><dd class="ui-stat-value">{{ $fmt($totals['status'][$name] ?? 0) }}</dd><dd class="ui-stat-sub">port</dd></div>
            @endforeach
            <div class="ui-stat"><dt class="ui-stat-label">Total port</dt><dd class="ui-stat-value">{{ $fmt($totals['port']) }}</dd></div>
        </dl>
    </section>

    @can('data.import')
        @if ($totals['all_stations'] > 0)
            <section class="ui-card" aria-labelledby="importAllTitle">
                <div class="ui-card-head">
                    <div>
                        <h2 id="importAllTitle" class="ui-card-title">Impor semua stasiun</h2>
                        <p class="ui-card-sub">Satu file untuk semua stasiun. Unduh template semua stasiun, isi kolom Stasiun di tiap baris, lalu unggah.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('import.upload') }}" enctype="multipart/form-data" class="ui-card-body flex flex-wrap items-end gap-2" data-lock-submit>
                    @csrf
                    <input type="hidden" name="target" value="odp-all">
                    <input type="hidden" name="mode" value="{{ \App\Imports\ImportService::MODE_UPSERT }}">
                    <div class="min-w-0 flex-1 sm:max-w-md">
                        <label for="file" class="ui-label">File Excel atau CSV</label>
                        <input id="file" name="file" type="file" accept=".xlsx,.csv" class="ui-input" required @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
                        @include('partials.field-error', ['name' => 'file'])
                    </div>
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch" data-busy-label="Membaca file...">Periksa file</button>
                    <p class="ui-help w-full">Port yang sudah ada diperbarui sesuai file, port baru ditambahkan, dan ODP yang stasiunnya diganti dipindah. Port yang tidak ada di file tidak dihapus. Kalau ada satu baris salah, seluruh file ditolak.</p>
                </form>
            </section>
        @endif
    @endcan

    <section class="ui-card" aria-labelledby="stationTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 id="stationTitle" class="ui-card-title">Stasiun</h2>
                <p class="ui-card-sub">Buka stasiun untuk melihat tabel port, mengunduh template, dan mengimpor datanya.</p>
            </div>
            <div class="flex w-full items-center gap-1.5 sm:w-auto">
                <label for="q" class="sr-only">Cari stasiun</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input sm:w-64" placeholder="Cari nama stasiun atau kota">
                <button type="submit" class="ui-btn ui-btn-touch">Cari</button>
            </div>
        </form>

        @if ($stations->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $search !== '' ? 'Tidak ada stasiun yang cocok.' : 'Belum ada stasiun. Tambahkan dulu di menu Stasiun.' }}</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="stasiun">Stasiun</th><th data-filter="kota">Kota</th><th class="num">ODC</th><th class="num">ODP</th><th class="num">Ada koordinat</th><th class="num">Tanpa koordinat</th>
                            @foreach (\App\Models\OdpPort::STATUSES as $name)<th class="num">{{ $name }}</th>@endforeach
                            <th class="num">Total port</th><th><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $stations, 'colspan' => 12])
                        @foreach ($stations as $station)
                            @php $byStatus = $ports[$station->id] ?? collect(); @endphp
                            <tr>
                                <td class="whitespace-nowrap font-semibold text-ink"><a href="{{ route('odp.show', $station) }}" class="hover:text-sky-action-deep">{{ $station->nama }}</a></td>
                                <td class="whitespace-nowrap">{{ $station->kota ?: '-' }}</td>
                                <td class="num">{{ $fmt($station->odc_count) }}</td>
                                <td class="num">{{ $fmt($station->odps_count) }}</td>
                                @php $unlocated = $station->odps_count - $station->located_count; @endphp
                                <td class="num {{ $station->located_count ? '' : 'text-slate-faint' }}">{{ $fmt($station->located_count) }}</td>
                                <td class="num {{ $unlocated ? 'font-semibold text-telat-amber' : 'text-slate-faint' }}">{{ $fmt($unlocated) }}</td>
                                @foreach (\App\Models\OdpPort::STATUSES as $name)
                                    <td class="num {{ ($byStatus[$name] ?? 0) ? '' : 'text-slate-faint' }}">{{ $fmt($byStatus[$name] ?? 0) }}</td>
                                @endforeach
                                <td class="num font-semibold text-ink">{{ $fmt($byStatus->sum()) }}</td>
                                <td class="whitespace-nowrap text-right"><a href="{{ route('odp.show', $station) }}" class="font-semibold text-sky-action-deep hover:text-sky-action">Buka</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $stations->links() }}
        @endif
    </section>
</x-layouts.app>
