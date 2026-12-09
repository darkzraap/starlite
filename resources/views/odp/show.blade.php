@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $badge = ['Terisi' => 'ui-badge-sky', 'Kosong' => '', 'Isolir' => 'ui-badge-telat', 'Dismantle' => 'ui-badge-belum'];
    $all = $counts->sum();
    // Kembali ke halaman daftar yang tadi dibuka (halaman dan pencarian ikut), bila datang dari sana.
    $previous = url()->previous();
    $back = parse_url($previous, PHP_URL_PATH) === parse_url(route('odp.index'), PHP_URL_PATH) ? $previous : route('odp.index');
@endphp
<x-layouts.app title="ODP Track {{ $station->nama }}" breadcrumb="Jaringan / ODP Track">
    <x-slot:actions>
        <a href="{{ route('odp.export', $station) }}" class="ui-btn" data-no-loading>Export Excel</a>
        @can('data.import')
            <a href="{{ route('odp.template', $station) }}" class="ui-btn" data-no-loading>Unduh template Excel</a>
            @if ($totals['odp'] > 0)
                <button type="button" class="ui-btn ui-btn-danger"
                        data-confirm="Semua {{ $fmt($totals['odp']) }} ODP dan {{ $fmt($all) }} port di {{ $station->nama }} akan dihapus permanen. Export Excel dulu kalau datanya masih perlu."
                        data-confirm-title="Hapus semua ODP {{ $station->nama }}?" data-confirm-ok="Hapus semua"
                        data-confirm-action="{{ route('odp.destroy-all', $station) }}">Hapus semua</button>
            @endif
        @endcan
    </x-slot:actions>

    <section class="ui-card" aria-labelledby="stationTitle">
        <div class="ui-card-head justify-start gap-2.5">
            <a href="{{ $back }}" class="ui-btn shrink-0"><i class="fa-solid fa-arrow-left text-[10px]" aria-hidden="true"></i> Kembali</a>
            <div class="min-w-0">
                <h2 id="stationTitle" class="ui-card-title truncate">{{ $station->nama }}</h2>
                <p class="ui-card-sub">{{ $station->kota ?: 'Kota belum diisi' }}</p>
            </div>
        </div>
        <dl class="grid grid-cols-3 divide-x divide-y divide-slate-divider sm:grid-cols-6 sm:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">ODC</dt><dd class="ui-stat-value">{{ $fmt($totals['odc']) }}</dd><dd class="ui-stat-sub">maks. {{ \App\Models\Odp::MAX_PER_ODC }} ODP per ODC</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">ODP</dt><dd class="ui-stat-value">{{ $fmt($totals['odp']) }}</dd></div>
            @foreach (\App\Models\OdpPort::STATUSES as $name)
                <div class="ui-stat"><dt class="ui-stat-label">{{ $name }}</dt><dd class="ui-stat-value">{{ $fmt($counts[$name] ?? 0) }}</dd><dd class="ui-stat-sub">port{{ $search !== '' ? ' sesuai pencarian' : '' }}</dd></div>
            @endforeach
        </dl>
    </section>

    @can('data.import')
        <section class="ui-card" aria-labelledby="importTitle">
            <div class="ui-card-head">
                <div>
                    <h2 id="importTitle" class="ui-card-title">Impor data stasiun ini</h2>
                    <p class="ui-card-sub">Unduh template, isi di Excel, lalu unggah. Template sudah berisi port yang tersimpan, jadi bisa langsung diedit.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('import.upload') }}" enctype="multipart/form-data" class="ui-card-body flex flex-wrap items-end gap-2" data-lock-submit>
                @csrf
                <input type="hidden" name="target" value="odp">
                <input type="hidden" name="mode" value="{{ \App\Imports\ImportService::MODE_UPSERT }}">
                <input type="hidden" name="station" value="{{ $station->id }}">
                <div class="min-w-0 flex-1 sm:max-w-md">
                    <label for="file" class="ui-label">File Excel atau CSV</label>
                    <input id="file" name="file" type="file" accept=".xlsx,.csv" class="ui-input" required @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
                    @include('partials.field-error', ['name' => 'file'])
                </div>
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch" data-busy-label="Membaca file...">Periksa file</button>
                <p class="ui-help w-full">Belum ada yang disimpan sebelum pratinjau dicek. Kalau ada satu baris salah, seluruh file ditolak.</p>
            </form>
        </section>
    @endcan


    @php $canEdit = auth()->user()->can('data.import'); @endphp
    <section class="ui-card" aria-labelledby="odpTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <h2 id="odpTitle" class="sr-only">Daftar port ODP {{ $station->nama }}</h2>
            <div class="-mx-1 flex max-w-full gap-1.5 overflow-x-auto px-1">
                <a href="{{ route('odp.show', [$station, ...array_filter(['q' => $search])]) }}" class="ui-pill {{ $status ? '' : 'ui-pill-active' }}" @if (! $status) aria-current="true" @endif>Semua <span class="ui-pill-count">{{ $fmt($all) }}</span></a>
                @foreach (\App\Models\OdpPort::STATUSES as $name)
                    <a href="{{ route('odp.show', [$station, ...array_filter(['status' => $name, 'q' => $search])]) }}" class="ui-pill {{ $status === $name ? 'ui-pill-active' : '' }}" @if ($status === $name) aria-current="true" @endif>{{ $name }} <span class="ui-pill-count">{{ $fmt($counts[$name] ?? 0) }}</span></a>
                @endforeach
            </div>
            <div class="flex w-full flex-wrap items-center gap-1.5 sm:w-auto sm:flex-nowrap">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input max-sm:basis-full sm:w-72" placeholder="Cari ODP, ODC, pelanggan, SN">
                <button type="submit" class="ui-btn ui-btn-touch">Cari</button>
                @if ($rows->isNotEmpty() || $canEdit)
                    <div class="relative shrink-0">
                        <button type="button" class="ui-btn ui-btn-touch" aria-controls="odpFreeze" aria-expanded="false">
                            Freeze kolom <span class="tabular-nums" data-freeze-count></span>
                        </button>
                        <div id="odpFreeze" class="ui-freeze-panel" data-freeze-panel="odpTable" aria-label="Pilih kolom yang di-freeze" hidden>
                            <p class="px-2 pt-1 pb-1.5 text-[10.5px] text-slate-muted">Kolom yang dicentang tetap terlihat di kiri saat tabel digeser.</p>
                            <div data-freeze-list></div>
                            <button type="button" class="ui-btn mt-1 w-full" data-freeze-clear>Lepas semua</button>
                        </div>
                    </div>
                @endif
                @if ($canEdit)
                    <button type="button" class="ui-btn ui-btn-primary ui-btn-touch shrink-0" data-odp-add>Tambah port</button>
                @endif
            </div>
        </form>

        @if ($rows->isEmpty() && ! $canEdit && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $search !== '' || $status ? 'Tidak ada port yang cocok dengan filter ini.' : 'Belum ada data ODP di stasiun ini.' }}</p>
        @else
            <div class="ui-table-wrap">
                <table id="odpTable" class="ui-table" data-freeze="odp"
                       @if ($canEdit) data-odp-table data-store-url="{{ route('odp.ports.store', $station) }}" data-statuses='@json(\App\Models\OdpPort::STATUSES)' @endif>
                    <thead>
                        <tr>
                            <th class="num">No</th>
                            <th data-filter="kode">Kode ODP</th><th data-filter="odc">ODC</th><th data-filter="port" class="num">Port</th><th data-filter="status_port">Status Port</th>
                            <th data-filter="id_pelanggan">ID Pelanggan</th><th data-filter="sn_ont">SN ONT</th><th data-filter="remark">Remark</th><th data-filter="status_odp">Status ODP</th>
                            <th data-filter="kota">Kota/Kabupaten</th><th data-filter="kecamatan">Kecamatan</th><th data-filter="kelurahan">Kelurahan</th>
                            <th data-filter="latitude" class="num">Latitude</th><th data-filter="longitude" class="num">Longitude</th><th data-filter="keterangan">Keterangan ODP</th><th data-filter="link_maps">Link Maps</th>
                            @if ($canEdit)<th class="ui-col-end"><span class="sr-only">Aksi</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $odp = $row->odp;
                                $values = [
                                    'kode' => $odp->kode, 'odc' => $odp->odc, 'port' => $row->port, 'status_port' => $row->status,
                                    'id_pelanggan' => $row->id_pelanggan, 'sn_ont' => $row->sn_ont, 'remark' => $row->remark, 'status_odp' => $odp->status,
                                    'kota' => $odp->kota, 'kecamatan' => $odp->kecamatan, 'kelurahan' => $odp->kelurahan,
                                    'latitude' => $odp->latitude, 'longitude' => $odp->longitude, 'keterangan' => $odp->keterangan, 'link_maps' => $odp->link_maps,
                                ];
                            @endphp
                            <tr @if ($canEdit) data-odp-row data-update-url="{{ route('odp.ports.update', [$station, $row]) }}" data-values='@json($values)' @endif>
                                <td class="num text-slate-muted">{{ $rows->firstItem() + $loop->index }}</td>
                                <td class="whitespace-nowrap font-semibold text-ink" data-field="kode"><span class="mono">{{ $odp->kode }}</span></td>
                                <td class="whitespace-nowrap" data-field="odc"><span class="mono">{{ $odp->odc }}</span></td>
                                <td class="num" data-field="port">{{ $row->port }}</td>
                                <td class="whitespace-nowrap" data-field="status_port"><span class="ui-badge {{ $badge[$row->status] ?? '' }}">{{ $row->status }}</span></td>
                                <td class="whitespace-nowrap" data-field="id_pelanggan"><span class="mono">{{ $row->id_pelanggan ?: '-' }}</span></td>
                                <td class="min-w-32 max-w-80 break-all" data-field="sn_ont"><span class="mono">{{ $row->sn_ont ?: '-' }}</span></td>
                                <td class="min-w-[160px]" data-field="remark">{{ $row->remark ?: '-' }}</td>
                                <td class="whitespace-nowrap" data-field="status_odp">{{ $odp->status ?: '-' }}</td>
                                <td class="whitespace-nowrap" data-field="kota">{{ $odp->kota ?: '-' }}</td>
                                <td class="whitespace-nowrap" data-field="kecamatan">{{ $odp->kecamatan ?: '-' }}</td>
                                <td class="whitespace-nowrap" data-field="kelurahan">{{ $odp->kelurahan ?: '-' }}</td>
                                <td class="num font-mono" data-field="latitude">{{ $odp->latitude ?? '-' }}</td>
                                <td class="num font-mono" data-field="longitude">{{ $odp->longitude ?? '-' }}</td>
                                <td class="min-w-[160px]" data-field="keterangan">{{ $odp->keterangan ?: '-' }}</td>
                                <td class="whitespace-nowrap" data-field="link_maps">
                                    @if ($odp->mapsUrl())<a href="{{ $odp->mapsUrl() }}" target="_blank" rel="noopener" class="font-semibold text-sky-action-deep hover:text-sky-action">Buka peta</a>@else - @endif
                                </td>
                                @if ($canEdit)
                                    <td class="ui-col-end whitespace-nowrap" data-odp-actions>
                                        <button type="button" class="ui-btn" data-odp-edit>Ubah</button>
                                        <button type="button" class="ui-btn ui-btn-danger"
                                                data-confirm="Port {{ $row->port }} di ODP {{ $odp->kode }} akan dihapus. Kalau ini port terakhir, ODP-nya ikut terhapus."
                                                data-confirm-title="Hapus port ini?" data-confirm-action="{{ route('odp.ports.destroy', [$station, $row]) }}">Hapus</button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr data-odp-empty>
                                <td colspan="17" class="py-4 text-center text-slate-muted">{{ $search !== '' || $status || \App\Support\ColumnFilter::active() ? 'Tidak ada port yang cocok dengan filter ini.' : 'Belum ada data ODP di stasiun ini. Klik Tambah port, atau impor template Excel.' }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>
</x-layouts.app>
