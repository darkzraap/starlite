@php $fmt = fn ($n) => number_format($n, 0, ',', '.'); @endphp
<x-layouts.app title="Attendance Harian" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="ringkasTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="ringkasTitle" class="ui-card-title">{{ $date->translatedFormat('l, d F Y') }}</h2>
                <p class="ui-card-sub">{{ $scoped ? 'Sales di bawah PIC '.auth()->user()->picName() : 'Semua sales' }} · jam sesuai zona waktu provinsi masing-masing</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" class="ui-btn ui-btn-touch" data-copy="{{ $waText }}">Salin ke WhatsApp</button>
                {{-- Isi Excel mengikuti tanggal, status, pencarian, dan filter kolom yang sedang dipakai. --}}
                <a href="{{ route('attendance.export', ['date' => $date->toDateString()] + request()->except('page', 'date')) }}" class="ui-btn ui-btn-touch" data-no-loading
                   title="Unduh Excel sesuai tanggal dan filter yang sedang dipakai">Unduh Excel</a>
                <a href="{{ route('attendance.odp-map', ['date' => $date->toDateString()]) }}" class="ui-btn ui-btn-touch" title="Peta perbandingan ODP plan dan aktual pada tanggal ini">Lihat Maps</a>
                @include('attendance._date-filter')
            </div>
        </div>
        <dl class="grid grid-cols-4 divide-x divide-y divide-slate-divider lg:grid-cols-8 lg:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">Sales</dt><dd class="ui-stat-value">{{ $fmt($stats['sales']) }}</dd><dd class="ui-stat-sub">akun aktif</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Hadir</dt><dd class="ui-stat-value text-hadir-green">{{ $fmt($stats['hadir']) }}</dd><dd class="ui-stat-sub">sudah clock-in</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Terlambat</dt><dd class="ui-stat-value {{ $stats['telat'] ? 'text-telat-amber' : '' }}">{{ $fmt($stats['telat']) }}</dd><dd class="ui-stat-sub">dari yang hadir</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Belum clock-in</dt><dd class="ui-stat-value {{ $stats['belumIn'] ? 'text-belum-red' : '' }}">{{ $fmt($stats['belumIn']) }}</dd><dd class="ui-stat-sub"><a href="{{ route('attendance.missing', ['date' => $date->toDateString()]) }}" class="font-semibold text-sky-action-deep hover:text-sky-action">Lihat daftar</a></dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Belum clock-out</dt><dd class="ui-stat-value {{ $stats['belumOut'] ? 'text-belum-red' : '' }}">{{ $fmt($stats['belumOut']) }}</dd><dd class="ui-stat-sub">masih di lapangan</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Izin</dt><dd class="ui-stat-value {{ $stats['izin'] ? 'text-izin-violet' : '' }}">{{ $fmt($stats['izin']) }}</dd><dd class="ui-stat-sub">disetujui PIC</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Kirim evidence</dt><dd class="ui-stat-value text-hadir-green">{{ $fmt($stats['evidence']) }}</dd><dd class="ui-stat-sub">sales, min. 1 ODP</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Alasan saja</dt><dd class="ui-stat-value {{ $stats['alasan'] ? 'text-telat-amber' : '' }}">{{ $fmt($stats['alasan']) }}</dd><dd class="ui-stat-sub">sales tidak berkunjung</dd></div>
        </dl>
    </section>

    <section class="ui-card" aria-labelledby="daftarTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <input type="hidden" name="date" value="{{ $date->toDateString() }}">
            <h2 id="daftarTitle" class="sr-only">Daftar absensi</h2>
            <div class="-mx-1 flex max-w-full gap-1.5 overflow-x-auto px-1">
                @foreach (\App\Http\Controllers\AttendanceController::FILTERS as $key => $label)
                    <a href="{{ route('attendance.index', array_filter(['date' => $date->toDateString(), 'status' => $key === 'semua' ? null : $key, 'q' => $search])) }}"
                       class="ui-pill {{ $filter === $key ? 'ui-pill-active' : '' }}" @if ($filter === $key) aria-current="true" @endif>
                        {{ $label }} <span class="ui-pill-count">{{ $fmt($counts[$key]) }}</span>
                    </a>
                @endforeach
            </div>
            <div class="flex w-full items-center gap-1.5 sm:w-auto">
                @if ($filter !== 'semua')<input type="hidden" name="status" value="{{ $filter }}">@endif
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input sm:w-60" placeholder="Cari nama, username, stasiun, PIC">
                <button type="submit" class="ui-btn ui-btn-touch">Cari</button>
            </div>
        </form>

        @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">
                @if ($search !== '' || $filter !== 'semua')
                    Tidak ada absensi yang cocok dengan filter ini.
                @elseif ($stats['sales'] === 0)
                    Belum ada akun sales{{ $scoped ? ' dengan PIC '.auth()->user()->picName() : '' }}.
                @else
                    Belum ada sales yang clock-in pada tanggal ini.
                @endif
            </p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table ui-table-grouped ui-table-compact">
                    <thead>
                        <tr>
                            <th rowspan="2" data-filter="sales">Sales</th><th rowspan="2" data-filter="pic">PIC</th>
                            <th rowspan="2" data-filter="masuk" class="num">Clock-in</th><th rowspan="2" data-filter="status">Status</th><th rowspan="2" data-filter="pulang" class="num">Clock-out</th>
                            <th colspan="5" scope="colgroup" class="ui-th-group ui-th-plan">Plan</th>
                            <th colspan="7" scope="colgroup" class="ui-th-group ui-th-aktual">Aktual</th>
                            <th rowspan="2">Foto</th><th rowspan="2">Lokasi</th><th rowspan="2"><span class="sr-only">Detail</span></th>
                        </tr>
                        <tr>
                            <th data-filter="stasiun_plan" data-filter-label="Stasiun plan" class="ui-th-plan">Stasiun</th>
                            <th data-filter="wilayah_plan" data-filter-label="Rencana wilayah plan" class="ui-th-plan">Rencana wilayah</th>
                            <th data-filter="odp_plan" data-filter-label="Kode ODP plan" class="ui-th-plan">ODP</th>
                            <th data-filter="target_visit" data-filter-label="Target visit" class="num ui-th-plan">Target visit</th>
                            <th data-filter="target_hc" data-filter-label="Target HC" class="num ui-th-plan">Target HC</th>
                            <th data-filter="stasiun_aktual" data-filter-label="Stasiun aktual" class="ui-th-aktual">Stasiun</th>
                            <th data-filter="odp_aktual" data-filter-label="Kode ODP dengan evidence" class="ui-th-aktual">ODP evidence</th>
                            <th data-filter="rumah" data-filter-label="Jumlah rumah dikunjungi" class="num ui-th-aktual">Rumah</th>
                            <th data-filter="wo" data-filter-label="WO aktual" class="num ui-th-aktual">WO</th>
                            <th data-filter="hc" data-filter-label="HC aktual" class="num ui-th-aktual">HC</th>
                            <th data-filter="ditolak" data-filter-label="Rumah ditolak" class="num ui-th-aktual">Ditolak</th>
                            <th data-filter="cid" data-filter-label="CID pelanggan" class="ui-th-aktual">CID</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $rows, 'colspan' => 20])
                        @foreach ($rows as $a)
                            @php
                                $houses = $a->houseCounts();
                                // CID per rumah WO dan HC; absensi lama (import atau input manual tanpa rumah) memakai daftar CID-nya.
                                $cids = $a->odpHouses()->filter(fn ($h) => in_array($h->hasil, \App\Models\OdpHouse::WITH_CID, true))
                                    ->map(fn ($h) => ['cid' => $h->cid, 'hasil' => $h->hasil])->values();
                                if ($cids->isEmpty() && $a->cid_list) {
                                    $cids = collect(explode(',', $a->cid_list))->map(fn ($c) => ['cid' => trim($c), 'hasil' => null])->filter(fn ($c) => $c['cid'] !== '')->values();
                                }
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap">
                                    <span class="block font-semibold text-ink">{{ $a->nama_sales }}</span>
                                    <span class="mono text-slate-muted">{{ $a->username }}</span>
                                </td>
                                <td class="whitespace-nowrap">{{ $picByUsername[strtolower($a->username)] ?: '-' }}</td>
                                <td class="num font-mono">{{ $a->jam_in ? substr($a->jam_in, 0, 5) : '-' }}</td>
                                <td class="whitespace-nowrap [&>.ui-badge]:flex [&>.ui-badge]:w-fit [&>.ui-badge+.ui-badge]:mt-0.5">@include('partials.attendance-status', ['a' => $a])</td>
                                <td class="num font-mono">@include('partials.jam-out', ['a' => $a])</td>
                                <td class="min-w-[100px]">{{ $a->stasiun_in ?: $a->stasiun ?: '-' }}</td>
                                <td class="min-w-[110px]">{{ $a->visit_kemana_in ?: '-' }}</td>
                                <td class="min-w-[96px]">@include('attendance._odp-list', ['visits' => $a->odpPlan(), 'photos' => false])</td>
                                <td class="num">{{ $a->target_visit ?? '-' }}</td>
                                <td class="num">{{ $a->target_closing_hc ?? '-' }}</td>
                                <td class="min-w-[100px]">{{ $a->stasiun_out ?: '-' }}@if ($a->visit_kemana_out)<span class="block text-slate-muted">{{ $a->visit_kemana_out }}</span>@endif</td>
                                <td class="min-w-[110px]">@include('attendance._odp-list', ['visits' => $a->odpDone(), 'photos' => true])@if ($a->odp_skip_reason)<span class="block font-semibold text-telat-amber" title="{{ $a->odp_skip_reason }}">Tidak berkunjung</span>@endif @include('attendance._odp-detail', ['a' => $a])</td>
                                <td class="num">{{ $houses['rumah'] ?: '-' }}</td>
                                <td class="num">{{ $a->aktual_wo ?? '-' }}</td>
                                <td class="num">{{ $a->aktual_hc ?? '-' }}</td>
                                <td class="num">{{ $a->aktual_ditolak ?? '-' }}@if ($houses['prospek'])<span class="block whitespace-nowrap text-slate-muted">{{ $houses['prospek'] }} prospek</span>@endif</td>
                                <td class="whitespace-nowrap">
                                    @forelse ($cids as $c)
                                        <span class="block leading-5">
                                            @if ($c['hasil'])<span class="inline-block w-6 text-[10px] font-semibold text-slate-muted">{{ $c['hasil'] }}</span>@endif
                                            <span class="mono {{ $c['cid'] ? 'text-ink' : 'text-belum-red' }}">{{ $c['cid'] ?: 'belum diisi' }}</span>
                                        </span>
                                    @empty
                                        -
                                    @endforelse
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($a->foto_in)@include('attendance._photo', ['type' => 'in'])@endif
                                    @if ($a->foto_out)@include('attendance._photo', ['type' => 'out'])@endif
                                    @unless ($a->foto_in || $a->foto_out)-@endunless
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($a->maps_in)<a href="{{ $a->maps_in }}" target="_blank" rel="noopener" class="block font-semibold text-sky-action-deep hover:text-sky-action">Clock-in</a>@endif
                                    @if ($a->maps_out)<a href="{{ $a->maps_out }}" target="_blank" rel="noopener" class="block font-semibold text-sky-action-deep hover:text-sky-action">Clock-out</a>@endif
                                    @unless ($a->maps_in || $a->maps_out)
                                        <span class="text-slate-muted">{{ str_starts_with((string) $a->koordinat_in, 'MANUAL') ? 'Input manual' : '-' }}</span>
                                    @endunless
                                </td>
                                <td class="whitespace-nowrap">
                                    <button type="button" class="ui-btn h-6! px-2! text-[10.5px]!" data-summary-url="{{ route('attendance.summary', $a) }}" data-summary-name="{{ $a->nama_sales }}">Detail</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>

    {{-- Pop up Detail sales: isinya dimuat saat tombol Detail di ujung kanan baris ditekan. --}}
    <dialog id="salesSummary" class="ui-dialog m-auto! w-[min(760px,calc(100vw-24px))]! text-left" aria-labelledby="salesSummaryTitle">
        <div data-summary-body></div>
    </dialog>
    @include('attendance._photo-dialog')
</x-layouts.app>
