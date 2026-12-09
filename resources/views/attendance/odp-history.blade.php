@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $keep = request()->except('page');
@endphp
<x-layouts.app title="Histori Kunjungan ODP" breadcrumb="Histori ODP & Rumah">
    <section class="ui-card" aria-labelledby="odpHistoryTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 id="odpHistoryTitle" class="ui-card-title">Histori kunjungan ODP</h2>
                <p class="ui-card-sub">Satu baris per sales per tanggal, dari riwayat absensi{{ $scoped ? ' · sales di bawah PIC '.auth()->user()->picName() : '' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <label for="dari" class="sr-only">Dari tanggal</label>
                <input id="dari" name="dari" type="date" value="{{ $from }}" class="ui-input w-auto! tabular-nums">
                <span class="text-slate-muted" aria-hidden="true">s/d</span>
                <label for="sampai" class="sr-only">Sampai tanggal</label>
                <input id="sampai" name="sampai" type="date" value="{{ $to }}" class="ui-input w-auto! tabular-nums">
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input w-44" placeholder="Nama sales atau kode ODP">
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Tampilkan</button>
                @if ($keep)<a href="{{ route('attendance.odp-history') }}" class="ui-btn ui-btn-touch">Reset</a>@endif
            </div>
        </form>
        <dl class="grid grid-cols-2 divide-x divide-y divide-slate-divider border-b border-slate-divider sm:grid-cols-3 lg:grid-cols-6 lg:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">Kunjungan ODP</dt><dd class="ui-stat-value">{{ $fmt($summary['visits']) }}</dd><dd class="ui-stat-sub">ODP ber-evidence</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Sales</dt><dd class="ui-stat-value">{{ $fmt($summary['sales']) }}</dd><dd class="ui-stat-sub">yang tercatat</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Rumah</dt><dd class="ui-stat-value">{{ $fmt($summary['rumah']) }}</dd><dd class="ui-stat-sub">dikunjungi di sekitar ODP</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Hasil HC</dt><dd class="ui-stat-value">{{ $fmt($summary['hc']) }}</dd><dd class="ui-stat-sub">WO {{ $fmt($summary['wo']) }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Ditolak</dt><dd class="ui-stat-value">{{ $fmt($summary['ditolak']) }}</dd><dd class="ui-stat-sub">{{ $fmt($summary['prospek']) }} prospek bisa dikunjungi lagi</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Tidak berkunjung</dt><dd class="ui-stat-value {{ $summary['skipped'] ? 'text-telat-amber' : '' }}">{{ $fmt($summary['skipped']) }}</dd><dd class="ui-stat-sub">hari dengan alasan</dd></div>
        </dl>

        @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $keep ? 'Tidak ada kunjungan ODP yang cocok dengan filter ini.' : 'Belum ada kunjungan ODP yang tercatat.' }}</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="tanggal" data-filter-label="Tanggal (contoh 07/12/2026)">Tanggal</th>
                            <th data-filter="odp" data-filter-label="Kode ODP dikunjungi">ODP aktual dikunjungi</th>
                            <th class="num">Total kunjungan</th>
                            <th data-filter="sales">Nama sales</th>
                            <th class="num">Rumah</th>
                            <th data-filter="wo" class="num">WO</th>
                            <th data-filter="hc" class="num">Hasil HC</th>
                            <th data-filter="ditolak" data-filter-label="Rumah ditolak" class="num">Ditolak</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $rows, 'colspan' => 9])
                        @foreach ($rows as $a)
                            @php $done = $a->odpDone(); @endphp
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('d M Y') }}</td>
                                <td class="min-w-[180px]">
                                    @if ($done->isNotEmpty())
                                        <span class="mono font-semibold text-ink">{{ $done->pluck('kode')->implode(', ') }}</span>
                                    @endif
                                    @if ($a->odp_skip_reason)
                                        <span class="block text-[10.5px] font-semibold text-telat-amber" title="{{ $a->odp_skip_reason }}">Tidak berkunjung</span>
                                        <span class="block max-w-[320px] truncate text-[10.5px] text-slate-muted">{{ $a->odp_skip_reason }}</span>
                                    @endif
                                </td>
                                <td class="num font-semibold text-ink">{{ $fmt($a->visits_count) }}</td>
                                <td class="whitespace-nowrap">
                                    <span class="block font-semibold text-ink">{{ $a->nama_sales }}</span>
                                    <span class="mono text-[10.5px] text-slate-muted">{{ $a->username }}</span>
                                </td>
                                <td class="num">{{ $a->odpHouses()->count() ?: '-' }}</td>
                                <td class="num">{{ $a->aktual_wo ?? ($a->jam_out ? 0 : '-') }}</td>
                                <td class="num">{{ $a->aktual_hc ?? ($a->jam_out ? 0 : '-') }}</td>
                                <td class="num">{{ $a->aktual_ditolak ?? ($a->jam_out ? 0 : '-') }}</td>
                                <td class="whitespace-nowrap">@include('attendance._odp-detail', ['a' => $a])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>

    @include('attendance._photo-dialog')
</x-layouts.app>
