@php
    use App\Support\GajiCalculator as G;
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $rp = fn ($n) => G::rupiah($n);
    $query = ['bulan' => $month, 'tahun' => $year];
@endphp
<x-layouts.app title="Hitung Gaji" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="periodeTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="periodeTitle" class="ui-card-title">Gaji sales {{ $label }}</h2>
                <p class="ui-card-sub">Berdasarkan Realisasi HC di absensi{{ $isRunning ? '. Bulan ini masih berjalan, angka bisa bertambah.' : '' }}</p>
            </div>
            <form method="GET" class="flex flex-wrap items-center gap-1.5" aria-label="Pilih periode">
                @if ($selected)<input type="hidden" name="sales" value="{{ $selected['user']->username }}">@endif
                <label for="bulan" class="sr-only">Bulan</label>
                <select id="bulan" name="bulan" class="ui-input w-auto!" onchange="this.form.requestSubmit()">
                    @foreach (G::MONTHS as $i => $name)<option value="{{ $i + 1 }}" @selected($month === $i + 1)>{{ $name }}</option>@endforeach
                </select>
                <label for="tahun" class="sr-only">Tahun</label>
                <select id="tahun" name="tahun" class="ui-input w-auto! tabular-nums" onchange="this.form.requestSubmit()">
                    @foreach ($years as $y)<option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>@endforeach
                </select>
                <noscript><button type="submit" class="ui-btn">Tampilkan</button></noscript>
                <button type="button" class="ui-btn ui-btn-touch" data-copy="{{ $rekapText }}">Salin rekap</button>
                <a href="{{ route('gaji.export', request()->except(['page', 'sales'])) }}" class="ui-btn ui-btn-touch" data-no-loading title="Unduh Excel rincian gaji bulan ini, sesuai filter kolom yang sedang dipakai">Unduh Excel</a>
            </form>
        </div>
        <dl class="grid grid-cols-2 divide-x divide-y divide-slate-divider sm:grid-cols-4 sm:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">Total gaji</dt><dd class="ui-stat-value text-hadir-green">{{ $rp($summary['total']) }}</dd><dd class="ui-stat-sub">{{ $fmt($summary['sales']) }} sales, {{ $fmt($summary['hc']) }} HC</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Capai target</dt><dd class="ui-stat-value">{{ $fmt($summary['capai']) }}<span class="text-[12px] font-semibold text-slate-muted"> / {{ $fmt($summary['sales']) }}</span></dd><dd class="ui-stat-sub">sisanya Rp 50.000 per HC</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Masuk tier</dt><dd class="ui-stat-value text-izin-violet">{{ $summary['tier'][1] }} · {{ $summary['tier'][2] }} · {{ $summary['tier'][3] }}</dd><dd class="ui-stat-sub">tier 1 · tier 2 · tier 3</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Reward barang</dt><dd class="ui-stat-value">{{ $summary['tier'][3] }} <span class="text-[12px] font-semibold text-slate-muted">orang</span></dd><dd class="ui-stat-sub">{{ $rp($summary['tier'][3] * 3000000) }}, di luar total gaji</dd></div>
        </dl>
    </section>

    @if ($selected)
        @include('gaji._detail', ['r' => $selected])
    @else
        <section class="ui-card" aria-labelledby="rekapTitle">
            <div class="ui-card-head"><h2 id="rekapTitle" class="ui-card-title">Hitungan per sales</h2></div>
            @if ($results->isEmpty() && ! \App\Support\ColumnFilter::active())
                <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada akun sales.</p>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th data-filter="sales">Sales</th><th data-filter="masuk">Tanggal masuk</th><th data-filter="target" class="num">Target</th><th data-filter="hc" class="num">Realisasi HC</th><th data-filter="status">Status</th>
                                <th data-filter="dasar" class="num">Gaji dasar</th><th data-filter="tier" class="num">Tier</th><th data-filter="reward">Reward</th><th data-filter="total" class="num">Total</th><th><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @include('partials.filter-empty', ['rows' => $results, 'colspan' => 10])
                            @foreach ($results as $r)
                                @php $u = $r['user']; @endphp
                                <tr class="{{ $r['belum_bergabung'] ? 'opacity-60' : '' }}">
                                    <td class="whitespace-nowrap">
                                        <span class="block font-semibold text-ink">{{ $u->name }}</span>
                                        <span class="text-[10.5px] text-slate-muted"><span class="mono">{{ $u->username }}</span> · PIC {{ $u->pic ?: '-' }}</span>
                                    </td>
                                    <td class="min-w-[150px]">@include('gaji._join', ['r' => $r, 'u' => $u])</td>
                                    @if ($r['belum_bergabung'])
                                        <td colspan="7" class="{{ $r['total_hc'] > 0 ? 'text-belum-red font-semibold' : 'text-slate-muted' }}">
                                            {{ $r['total_hc'] > 0 ? "Tanggal masuk lebih lambat dari periode ini, padahal ada {$r['total_hc']} HC tercatat. Periksa tanggal masuk." : 'Belum bergabung pada periode ini, tidak ada gaji.' }}
                                        </td>
                                    @else
                                        <td class="num"><span class="block font-semibold text-ink">{{ $r['target'] }}</span><span class="block text-[10px] text-slate-muted">{{ $r['is_full'] ? 'full bulan' : $r['hari_aktif'].' hari x 2' }}</span></td>
                                        <td class="num"><span class="block font-semibold {{ $r['capai'] ? 'text-hadir-green' : 'text-belum-red' }}">{{ $r['total_hc'] }}</span><span class="block text-[10px] text-slate-muted">{{ $r['hari_hadir'] }} hari hadir</span></td>
                                        <td><span class="ui-badge {{ $r['capai'] ? 'ui-badge-hadir' : 'ui-badge-belum' }}">{{ $r['capai'] ? 'Capai target' : 'Tidak capai' }}</span></td>
                                        <td class="num"><span class="block">{{ $rp($r['gaji_dasar']) }}</span><span class="block text-[10px] text-slate-muted">{{ $r['hc_dasar'] }} HC x {{ $r['capai'] ? '66.667' : '50.000' }}</span></td>
                                        <td class="num">
                                            @if ($r['tier'])
                                                <span class="block">{{ $rp($r['gaji_tier']) }}</span><span class="block text-[10px] text-slate-muted">{{ $r['hc_lebih'] }} HC x {{ $fmt($r['fee_tier']) }} · tier {{ $r['tier'] }}</span>
                                            @else - @endif
                                        </td>
                                        <td class="whitespace-nowrap">{!! $r['reward'] ? '<span class="ui-badge ui-badge-telat">Barang '.$rp($r['reward']).'</span>' : '-' !!}</td>
                                        <td class="num font-semibold text-ink whitespace-nowrap">{{ $rp($r['total']) }}</td>
                                    @endif
                                    <td><a href="{{ route('gaji.index', [...$query, 'sales' => $u->username]) }}" class="ui-btn">Rincian</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="font-semibold text-ink">
                                <td colspan="2">Total {{ $fmt($tableSummary['sales']) }} sales</td>
                                <td></td>
                                <td class="num">{{ $fmt($tableSummary['hc']) }}</td>
                                <td>{{ $tableSummary['capai'] }} capai</td>
                                <td class="num">{{ $rp($tableSummary['gaji_dasar']) }}</td>
                                <td class="num">{{ $rp($tableSummary['gaji_tier']) }}</td>
                                <td>{{ $tableSummary['tier'][3] ? $tableSummary['tier'][3].' barang' : '-' }}</td>
                                <td class="num whitespace-nowrap">{{ $rp($tableSummary['total']) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                {{ $results->links() }}
            @endif
        </section>
    @endif
</x-layouts.app>
