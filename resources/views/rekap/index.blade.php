@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $km = fn ($n) => number_format($n, 2, ',', '.');
    $keep = array_filter(['q' => $search, 'status' => $status]);
@endphp
<x-layouts.app title="Rekap Akumulasi" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="rekapTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 id="rekapTitle" class="ui-card-title">Akumulasi kehadiran dan capaian</h2>
                <p class="ui-card-sub">
                    {{ $all ? 'Semua tanggal yang punya absensi' : \Carbon\CarbonImmutable::parse($from)->translatedFormat('d M Y').' sampai '.\Carbon\CarbonImmutable::parse($to)->translatedFormat('d M Y') }}
                    · <span class="tabular-nums">{{ $fmt($days) }}</span> hari{{ $scoped ? ' · PIC '.auth()->user()->picName() : '' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @unless ($all)
                    <label for="dari" class="sr-only">Dari tanggal</label>
                    <input id="dari" name="dari" type="date" value="{{ $from }}" class="ui-input w-auto! tabular-nums">
                    <span class="text-slate-muted" aria-hidden="true">s/d</span>
                    <label for="sampai" class="sr-only">Sampai tanggal</label>
                    <input id="sampai" name="sampai" type="date" value="{{ $to }}" class="ui-input w-auto! tabular-nums">
                @endunless
                <label for="status" class="sr-only">Status kontrak</label>
                <select id="status" name="status" class="ui-input w-auto!">
                    <option value="">Semua kontrak</option>
                    @foreach (['Inhouse', 'Freelance'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>@endforeach
                </select>
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input w-40" placeholder="Cari sales">
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Tampilkan</button>
                <a href="{{ route('rekap.export', request()->except('page')) }}" class="ui-btn ui-btn-touch" data-no-loading title="Unduh Excel sesuai periode dan filter yang sedang dipakai">Unduh Excel</a>
                @if ($all)
                    <a href="{{ route('rekap.index', $keep) }}" class="ui-btn ui-btn-touch">Pakai rentang</a>
                @else
                    <a href="{{ route('rekap.index', [...$keep, 'semua' => 1]) }}" class="ui-btn ui-btn-touch">Semua tanggal</a>
                @endif
            </div>
        </form>
        <dl class="grid grid-cols-3 divide-x divide-y divide-slate-divider sm:grid-cols-6 sm:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">Hadir</dt><dd class="ui-stat-value text-hadir-green">{{ $fmt($totals['hadir']) }}</dd><dd class="ui-stat-sub">total clock-in</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Terlambat</dt><dd class="ui-stat-value {{ $totals['telat'] ? 'text-telat-amber' : '' }}">{{ $fmt($totals['telat']) }}</dd><dd class="ui-stat-sub">dari yang hadir</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Belum clock-in</dt><dd class="ui-stat-value {{ $totals['belum_in'] ? 'text-belum-red' : '' }}">{{ $fmt($totals['belum_in']) }}</dd><dd class="ui-stat-sub">hari-orang</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Izin</dt><dd class="ui-stat-value {{ $totals['izin'] ? 'text-izin-violet' : '' }}">{{ $fmt($totals['izin']) }}</dd><dd class="ui-stat-sub">disetujui</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Closing HC</dt><dd class="ui-stat-value">{{ $fmt($totals['hc']) }}<span class="text-[12px] font-semibold text-slate-muted"> / {{ $fmt($totals['target_hc']) }}</span></dd><dd class="ui-stat-sub">realisasi / target</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Jarak rute</dt><dd class="ui-stat-value">{{ $km($totals['km']) }}</dd><dd class="ui-stat-sub">km total</dd></div>
        </dl>
    </section>

    <section class="ui-card" aria-label="Rekap per sales">
        @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada sales yang cocok dengan filter ini.</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="sales">Sales</th><th data-filter="kontrak">Kontrak</th><th data-filter="stasiun">Stasiun</th>
                            <th data-filter="belum_in" class="num">Belum in</th><th data-filter="izin" class="num">Izin</th><th data-filter="hadir" class="num">Hadir</th><th data-filter="tepat" class="num">Tepat</th><th data-filter="telat" class="num">Telat</th>
                            <th data-filter="belum_out" class="num">Belum out</th><th data-filter="lengkap" class="num">Lengkap</th><th data-filter="km" class="num">Km</th>
                            <th data-filter="visit" class="num">Visit</th><th data-filter="odp_plan" class="num">ODP plan</th><th data-filter="odp_aktual" class="num">ODP evidence</th>
                            <th data-filter="rumah" class="num">Rumah</th><th data-filter="wo" class="num">WO</th><th data-filter="target_hc" class="num">Target HC</th><th data-filter="hc" class="num">HC</th><th data-filter="ditolak" class="num">Ditolak</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $rows, 'colspan' => 19])
                        @foreach ($rows as $r)
                            @php $u = $r['user']; @endphp
                            <tr>
                                <td class="whitespace-nowrap"><span class="block font-semibold text-ink">{{ $u->name }}</span><span class="mono text-slate-muted">{{ $u->username }}</span></td>
                                <td>{{ $u->status ?: '-' }}</td>
                                <td class="min-w-[130px]">{{ $u->stasiun ?: '-' }}<span class="block text-[10.5px] text-slate-muted">{{ $u->provinsi ?: '-' }}</span></td>
                                <td class="num {{ $r['belum_in'] ? 'text-belum-red font-semibold' : '' }}">{{ $r['belum_in'] }}</td>
                                <td class="num {{ $r['izin'] ? 'text-izin-violet font-semibold' : '' }}">{{ $r['izin'] }}@if ($r['izin_pending'])<span class="block text-[10px] font-normal text-telat-amber">+{{ $r['izin_pending'] }} menunggu</span>@endif</td>
                                <td class="num font-semibold text-ink">{{ $r['hadir'] }}</td>
                                <td class="num">{{ $r['tepat'] }}</td>
                                <td class="num {{ $r['telat'] ? 'text-telat-amber font-semibold' : '' }}">{{ $r['telat'] }}</td>
                                <td class="num {{ $r['belum_out'] ? 'text-belum-red' : '' }}">{{ $r['belum_out'] }}</td>
                                <td class="num">{{ $r['lengkap'] }}@if ($r['susulan'])<span class="block text-[10px] whitespace-nowrap text-telat-amber">{{ $r['susulan'] }} susulan</span>@endif</td>
                                <td class="num">{{ $km($r['km']) }}<span class="block text-[10px] text-slate-muted">rata {{ $km($r['km_avg']) }}</span></td>
                                <td class="num">{{ $r['target_visit'] }}</td>
                                <td class="num">{{ $r['odp_plan'] }}</td>
                                <td class="num {{ $r['odp_aktual'] < $r['odp_plan'] ? 'font-semibold text-telat-amber' : '' }}">{{ $r['odp_aktual'] }}</td>
                                <td class="num">{{ $r['rumah'] }}</td>
                                <td class="num">{{ $r['wo'] }}</td>
                                <td class="num">{{ $r['target_hc'] }}</td>
                                <td class="num font-semibold {{ $r['target_hc'] && $r['hc'] >= $r['target_hc'] ? 'text-hadir-green' : 'text-ink' }}">{{ $r['hc'] }}</td>
                                <td class="num">{{ $r['ditolak'] }}@if ($r['prospek'])<span class="block text-[10px] whitespace-nowrap text-slate-muted">{{ $r['prospek'] }} prospek</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>
</x-layouts.app>
