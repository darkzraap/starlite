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
        @if ($rows->isEmpty())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada sales yang cocok dengan filter ini.</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th>Sales</th><th>Kontrak</th><th>Stasiun</th>
                            <th class="num">Belum in</th><th class="num">Izin</th><th class="num">Hadir</th><th class="num">Tepat</th><th class="num">Telat</th>
                            <th class="num">Belum out</th><th class="num">Lengkap</th><th class="num">Km</th>
                            <th class="num">Visit</th><th class="num">WO</th><th class="num">Target HC</th><th class="num">HC</th>
                        </tr>
                    </thead>
                    <tbody>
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
                                <td class="num">{{ $r['lengkap'] }}</td>
                                <td class="num">{{ $km($r['km']) }}<span class="block text-[10px] text-slate-muted">rata {{ $km($r['km_avg']) }}</span></td>
                                <td class="num">{{ $r['target_visit'] }}</td>
                                <td class="num">{{ $r['wo'] }}<span class="block text-[10px] text-slate-muted">pending {{ $r['pending_wo'] }}</span></td>
                                <td class="num">{{ $r['target_hc'] }}</td>
                                <td class="num font-semibold {{ $r['target_hc'] && $r['hc'] >= $r['target_hc'] ? 'text-hadir-green' : 'text-ink' }}">{{ $r['hc'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>
</x-layouts.app>
