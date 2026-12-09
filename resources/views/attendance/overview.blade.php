@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', '.');
    $percent = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100) : null;
    $dayCount = (int) $from->diffInDays($to) + 1;
    $keep = array_filter(['pic' => $pic]);
    $houseBadge = [\App\Models\OdpHouse::WO => 'ui-badge-sky', \App\Models\OdpHouse::HC => 'ui-badge-hadir', \App\Models\OdpHouse::DITOLAK => 'ui-badge-belum'];
    // Warna grafik mengikuti arti warna status di aplikasi: hijau hadir dan HC, kuning terlambat, ungu izin, merah belum dan ditolak.
    $green = '#047857'; $red = '#be123c'; $sky = '#0284c7';
    $topHc = $perSales->filter(fn ($r) => $r['hc'] > 0)->take(10)->values();
    $split = collect([['HC', $totals['hc'], $green], ['WO', $totals['wo'], $sky], ['Ditolak', $totals['ditolak'], $red]])->filter(fn ($p) => $p[1] > 0)->values();
    $splitTotal = $split->sum(1);
    $rangeText = $from->isSameDay($to) ? $from->translatedFormat('l, d M Y') : $from->translatedFormat('d M Y').' s/d '.$to->translatedFormat('d M Y');
@endphp
<x-layouts.app title="Ringkasan" breadcrumb="Data Harian">
    <div class="space-y-3">
        <section class="ui-card" aria-labelledby="overviewTitle">
            <form method="GET" class="ui-card-head flex-wrap" aria-label="Rentang tanggal">
                <div>
                    <h2 id="overviewTitle" class="ui-card-title">Ringkasan sales</h2>
                    <p class="ui-card-sub">
                        {{ $rangeText }} · <span class="tabular-nums">{{ $dayCount }}</span> hari · <span class="tabular-nums">{{ $salesCount }}</span> sales{{ $scoped ? ' di bawah PIC '.auth()->user()->picName() : ($pic ? ' PIC '.$pic : '') }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <label for="dari" class="sr-only">Dari tanggal</label>
                    <input id="dari" name="dari" type="date" value="{{ $from->toDateString() }}" max="{{ $today->toDateString() }}" class="ui-input w-auto! tabular-nums">
                    <span class="text-slate-muted" aria-hidden="true">s/d</span>
                    <label for="sampai" class="sr-only">Sampai tanggal</label>
                    <input id="sampai" name="sampai" type="date" value="{{ $to->toDateString() }}" max="{{ $today->toDateString() }}" class="ui-input w-auto! tabular-nums">
                    @if ($pics)
                        <label for="pic" class="sr-only">PIC</label>
                        <select id="pic" name="pic" class="ui-input w-auto!">
                            <option value="">Semua PIC</option>
                            @foreach ($pics as $name)
                                <option value="{{ $name }}" @selected($pic === $name)>{{ $name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Tampilkan</button>
                </div>
            </form>
            <nav class="flex max-w-full gap-1.5 overflow-x-auto border-b border-slate-divider px-3 py-2" aria-label="Rentang cepat">
                @foreach (\App\Http\Controllers\SalesOverviewController::PRESETS as $key => $name)
                    <a href="{{ route('attendance.overview', [...$keep, 'rentang' => $key]) }}" class="ui-pill {{ $preset === $key ? 'ui-pill-active' : '' }}" @if ($preset === $key) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </nav>
            @if ($clamped)
                <div class="ui-note ui-note-telat mx-3 mt-2.5" role="status"><p>Rentang paling panjang {{ \App\Http\Controllers\SalesOverviewController::MAX_DAYS }} hari, jadi yang ditampilkan {{ $rangeText }}.</p></div>
            @endif

            <dl class="grid grid-cols-2 divide-x divide-y divide-slate-divider sm:grid-cols-3 lg:grid-cols-5 {{ $clamped ? 'mt-2.5 border-t border-slate-divider' : '' }}">
                <div class="ui-stat"><dt class="ui-stat-label">Sales hadir</dt><dd class="ui-stat-value">{{ $fmt($activeSales) }}</dd><dd class="ui-stat-sub">dari {{ $fmt($salesCount) }} sales, minimal sekali</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Kehadiran</dt><dd class="ui-stat-value">{{ $fmt($totals['hadir']) }}</dd><dd class="ui-stat-sub">{{ $fmt($totals['telat']) }} terlambat</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Belum clock-in</dt><dd class="ui-stat-value {{ $totals['belum_in'] ? 'text-belum-red' : '' }}">{{ $fmt($totals['belum_in']) }}</dd><dd class="ui-stat-sub">hari tanpa clock-in · izin {{ $fmt($totals['izin']) }} hari</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Belum clock-out</dt><dd class="ui-stat-value {{ $totals['belum_out'] ? 'text-belum-red' : '' }}">{{ $fmt($totals['belum_out']) }}</dd><dd class="ui-stat-sub">{{ $fmt($totals['susulan']) }} clock-out susulan</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">ODP dikunjungi</dt><dd class="ui-stat-value">{{ $fmt($totals['odp_aktual']) }}</dd><dd class="ui-stat-sub">dari plan {{ $fmt($totals['odp_plan']) }}</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Rumah</dt><dd class="ui-stat-value">{{ $fmt($totals['rumah']) }}</dd><dd class="ui-stat-sub">dicatat di sekitar ODP</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">WO</dt><dd class="ui-stat-value">{{ $fmt($totals['wo']) }}</dd><dd class="ui-stat-sub">{{ $fmt($closings->filter(fn ($e) => $e['house']->cid)->count()) }} CID WO &amp; HC tercatat</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">HC</dt><dd class="ui-stat-value text-hadir-green">{{ $fmt($totals['hc']) }}</dd><dd class="ui-stat-sub">target {{ $fmt($totals['target_hc']) }}{{ $percent($totals['hc'], $totals['target_hc']) !== null ? ' · '.$percent($totals['hc'], $totals['target_hc']).'%' : '' }}</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Ditolak</dt><dd class="ui-stat-value {{ $totals['ditolak'] ? 'text-belum-red' : '' }}">{{ $fmt($totals['ditolak']) }}</dd><dd class="ui-stat-sub">{{ $fmt($houseSplit['prospek']) }} prospek · {{ $fmt($houseSplit['tidak_berminat']) }} tidak berminat</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Jarak GPS</dt><dd class="ui-stat-value">{{ number_format($totals['km'], 1, ',', '.') }} km</dd><dd class="ui-stat-sub">total semua sales</dd></div>
            </dl>
        </section>

        <div class="grid gap-3 lg:grid-cols-2">
            <section class="ui-card" aria-labelledby="chartAttendance">
                <div class="ui-card-head"><div><h2 id="chartAttendance" class="ui-card-title">Kehadiran per hari</h2><p class="ui-card-sub">Jumlah sales per status clock-in</p></div></div>
                @include('attendance._chart-columns', ['title' => 'Kehadiran', 'days' => $daily, 'series' => [
                    'tepat' => ['Tepat waktu', 'hadir-green'], 'telat' => ['Terlambat', 'telat-amber'], 'izin' => ['Izin', 'izin-violet'], 'belum' => ['Belum clock-in', 'belum-red'],
                ]])
            </section>

            <section class="ui-card" aria-labelledby="chartHouses">
                <div class="ui-card-head"><div><h2 id="chartHouses" class="ui-card-title">Hasil rumah per hari</h2><p class="ui-card-sub">HC, WO, dan ditolak dari semua sales</p></div></div>
                @include('attendance._chart-columns', ['title' => 'Hasil rumah', 'days' => $daily, 'series' => [
                    'hc' => ['HC', 'hadir-green'], 'wo' => ['WO', 'sky-action'], 'ditolak' => ['Ditolak', 'belum-red'],
                ]])
            </section>

            <section class="ui-card" aria-labelledby="chartTopHc">
                <div class="ui-card-head"><div><h2 id="chartTopHc" class="ui-card-title">HC per sales</h2><p class="ui-card-sub">10 sales dengan HC terbanyak</p></div></div>
                @if ($topHc->isEmpty())
                    <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada HC di rentang ini.</p>
                @else
                    @php
                        $hcChart = [
                            'type' => 'ranked',
                            'labels' => $topHc->map(fn ($r) => $r['user']->name)->all(),
                            'series' => [['label' => 'HC', 'color' => 'sky-action', 'data' => $topHc->pluck('hc')->all()]],
                            'extra' => $topHc->map(fn ($r) => [['Target HC', $r['target_hc']], ['WO', $r['wo']]])->all(),
                        ];
                    @endphp
                    <div class="px-3 pt-2 pb-3">
                        <div class="relative" style="height: {{ $topHc->count() * 26 + 8 }}px">
                            <canvas role="img" aria-label="HC per sales: {{ $topHc->map(fn ($r) => $r['user']->name.' '.$r['hc'])->implode(', ') }}" data-chart></canvas>
                            <script type="application/json" data-chart-data>@json($hcChart)</script>
                        </div>
                    </div>
                    <details class="border-t border-slate-divider">
                        <summary class="cursor-pointer px-3 py-1.5 text-[11px] font-semibold text-sky-action-deep hover:text-sky-action">Lihat tabel</summary>
                        <div class="max-h-64 overflow-auto border-t border-slate-divider">
                            <table class="ui-table ui-table-compact">
                                <thead><tr><th>Sales</th><th class="num">HC</th><th class="num">Target HC</th><th class="num">WO</th></tr></thead>
                                <tbody>
                                    @foreach ($topHc as $row)
                                        <tr><td class="whitespace-nowrap">{{ $row['user']->name }}</td><td class="num font-semibold text-ink">{{ $row['hc'] }}</td><td class="num">{{ $row['target_hc'] }}</td><td class="num">{{ $row['wo'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </section>

            <section class="ui-card" aria-labelledby="chartProgress">
                <div class="ui-card-head"><div><h2 id="chartProgress" class="ui-card-title">Capaian rentang ini</h2><p class="ui-card-sub">Pembagian hasil rumah dan capaian dari target</p></div></div>
                <div class="space-y-4 px-3 py-3 text-[11px]">
                    <div>
                        <p class="mb-1.5 font-semibold text-slate-body">Hasil rumah <span class="font-normal text-slate-muted">· {{ $fmt($splitTotal) }} rumah</span></p>
                        @if ($splitTotal)
                            <div class="flex h-7 gap-[2px]" role="img" aria-label="{{ $split->map(fn ($p) => $p[0].' '.$p[1].' ('.round($p[1] / $splitTotal * 100).'%)')->implode(', ') }}">
                                @foreach ($split as [$name, $value, $color])
                                    @php $share = round($value / $splitTotal * 100); @endphp
                                    <span class="flex min-w-0 items-center overflow-visible rounded-[4px] px-1.5 text-[10.5px] font-semibold text-white" style="flex: {{ $value }} 1 0; background: {{ $color }}"
                                          tabindex="0" data-tip-title="{{ $name }}" data-tip="{{ json_encode([[$name, $value, $color], ['Bagian', $share.'%', null]]) }}">{{ $share >= 12 ? $share.'%' : '' }}</span>
                                @endforeach
                            </div>
                            <p class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-slate-body">
                                @foreach ($split as [$name, $value, $color])
                                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-[2px]" style="background: {{ $color }}"></span>{{ $name }} <span class="font-semibold tabular-nums text-ink">{{ $fmt($value) }}</span></span>
                                @endforeach
                            </p>
                        @else
                            <p class="text-slate-muted">Belum ada hasil rumah di rentang ini.</p>
                        @endif
                    </div>
                    @foreach ([['HC dari target', $totals['hc'], $totals['target_hc']], ['ODP dikunjungi dari plan', $totals['odp_aktual'], $totals['odp_plan']]] as [$name, $value, $whole])
                        @php $p = $percent($value, $whole); @endphp
                        <div>
                            <p class="mb-1 flex items-baseline justify-between gap-2">
                                <span class="font-semibold text-slate-body">{{ $name }}</span>
                                <span class="tabular-nums text-slate-muted"><span class="font-semibold text-ink">{{ $p !== null ? $p.'%' : '-' }}</span> · {{ $fmt($value) }} / {{ $fmt($whole) }}</span>
                            </p>
                            <div class="h-2 rounded-full bg-sky-edge" role="meter" aria-label="{{ $name }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $p ?? 0) }}">
                                <div class="h-2 rounded-full bg-sky-action" style="width: {{ min(100, $p ?? 0) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- Per sales: angka yang sama dengan Rekap Akumulasi untuk rentang ini. --}}
        <section class="ui-card" aria-labelledby="overviewSales">
            <div class="ui-card-head">
                <div><h2 id="overviewSales" class="ui-card-title">Ringkasan per sales</h2><p class="ui-card-sub">Diurutkan dari HC terbanyak</p></div>
                <a href="{{ route('rekap.index', ['dari' => $from->toDateString(), 'sampai' => $to->toDateString()]) }}" class="ui-btn ui-btn-touch">Buka Rekap Akumulasi</a>
            </div>
            @if ($perSales->isEmpty())
                <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada akun sales.</p>
            @else
                <div class="ui-table-wrap max-h-[480px]!">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th>Sales</th><th>PIC</th><th class="num">Hadir</th><th class="num">Terlambat</th><th class="num">Izin</th><th class="num">Belum in</th>
                                <th class="num">ODP</th><th class="num">Rumah</th><th class="num">WO</th><th class="num">HC</th><th class="num">Target HC</th><th class="num">Capaian</th>
                                <th class="num">Ditolak</th><th class="num">Prospek</th><th class="num">Jarak</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($perSales as $r)
                                @php $p = $percent($r['hc'], $r['target_hc']); @endphp
                                <tr>
                                    <td class="whitespace-nowrap"><span class="block font-semibold text-ink">{{ $r['user']->name }}</span><span class="mono text-slate-muted">{{ $r['user']->username }}</span></td>
                                    <td class="whitespace-nowrap">{{ $r['user']->pic ?: '-' }}</td>
                                    <td class="num">{{ $r['hadir'] }}</td>
                                    <td class="num">{{ $r['telat'] ?: '-' }}</td>
                                    <td class="num">{{ $r['izin'] ?: '-' }}</td>
                                    <td class="num {{ $r['belum_in'] ? 'text-belum-red' : '' }}">{{ $r['belum_in'] ?: '-' }}</td>
                                    <td class="num whitespace-nowrap">{{ $r['odp_aktual'] }}<span class="text-slate-muted"> / {{ $r['odp_plan'] }}</span></td>
                                    <td class="num">{{ $r['rumah'] ?: '-' }}</td>
                                    <td class="num">{{ $r['wo'] ?: '-' }}</td>
                                    <td class="num font-semibold text-ink">{{ $r['hc'] ?: '-' }}</td>
                                    <td class="num">{{ $r['target_hc'] ?: '-' }}</td>
                                    <td class="num">
                                        @if ($p !== null)<span class="ui-badge {{ $p >= 100 ? 'ui-badge-hadir' : 'ui-badge-belum' }}">{{ $p }}%</span>@else - @endif
                                    </td>
                                    <td class="num">{{ $r['ditolak'] ?: '-' }}</td>
                                    <td class="num">{{ $r['prospek'] ?: '-' }}</td>
                                    <td class="num whitespace-nowrap">{{ $r['km'] ? number_format($r['km'], 1, ',', '.').' km' : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="grid gap-3 xl:grid-cols-2">
            {{-- WO dan HC beserta CID --}}
            <section class="ui-card" aria-labelledby="overviewClosings">
                <div class="ui-card-head"><div><h2 id="overviewClosings" class="ui-card-title">WO &amp; HC <span class="tabular-nums">({{ $fmt($closings->count()) }})</span></h2><p class="ui-card-sub">Rumah WO dan HC dengan CID pelanggannya</p></div></div>
                @if ($closings->isEmpty())
                    <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada rumah yang dicatat sebagai WO atau HC.</p>
                @else
                    <div class="ui-table-wrap max-h-[360px]!">
                        <table class="ui-table ui-table-compact">
                            <thead><tr><th>Tanggal</th><th>Sales</th><th>Hasil</th><th>CID</th><th>ODP · rumah</th></tr></thead>
                            <tbody>
                                @foreach ($closings as ['house' => $h, 'attendance' => $a, 'kode' => $kode, 'no' => $no])
                                    <tr>
                                        <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('d M') }}</td>
                                        <td class="whitespace-nowrap">{{ $a->nama_sales }}</td>
                                        <td><span class="ui-badge {{ $houseBadge[$h->hasil] }}">{{ $h->hasil }}</span></td>
                                        <td class="mono whitespace-nowrap font-semibold {{ $h->cid ? 'text-ink' : 'text-belum-red' }}">{{ $h->cid ?: 'belum diisi' }}</td>
                                        <td class="whitespace-nowrap"><span class="mono">{{ $kode }}</span> · Rumah {{ $no }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Prospek --}}
            <section class="ui-card" aria-labelledby="overviewProspects">
                <div class="ui-card-head">
                    <div><h2 id="overviewProspects" class="ui-card-title">Prospek <span class="tabular-nums">({{ $fmt($prospects->count()) }})</span></h2><p class="ui-card-sub">Diurutkan dari visit kembali paling awal</p></div>
                    <a href="{{ route('attendance.prospects', ['dari' => $from->toDateString(), 'sampai' => $to->toDateString()]) }}" class="ui-btn ui-btn-touch">Buka Prospek Rumah</a>
                </div>
                @if ($prospects->isEmpty())
                    <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada rumah yang dicatat sebagai prospek.</p>
                @else
                    <div class="ui-table-wrap max-h-[360px]!">
                        <table class="ui-table ui-table-compact">
                            <thead><tr><th>Visit kembali</th><th>Prospek</th><th>No HP</th><th>Sales</th><th>ODP · rumah</th></tr></thead>
                            <tbody>
                                @foreach ($prospects as ['house' => $h, 'attendance' => $a, 'kode' => $kode, 'no' => $no])
                                    <tr>
                                        <td class="whitespace-nowrap tabular-nums {{ $h->tanggal_kembali && $h->tanggal_kembali->lt($today) ? 'text-belum-red' : '' }}">{{ $h->tanggal_kembali?->translatedFormat('D, d M') ?? '-' }}</td>
                                        <td><span class="font-semibold text-ink">{{ $h->nama ?: '-' }}</span>@if ($h->alamat)<span class="block text-slate-muted">{{ $h->alamat }}</span>@endif</td>
                                        <td class="mono whitespace-nowrap">
                                            @if ($h->no_hp)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $h->no_hp) }}" class="font-semibold text-sky-action-deep hover:text-sky-action">{{ $h->no_hp }}</a>@else - @endif
                                        </td>
                                        <td class="whitespace-nowrap">{{ $a->nama_sales }}</td>
                                        <td class="whitespace-nowrap"><span class="mono">{{ $kode }}</span> · Rumah {{ $no }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Tidak berminat --}}
            <section class="ui-card" aria-labelledby="overviewRefusals">
                <div class="ui-card-head"><div><h2 id="overviewRefusals" class="ui-card-title">Tidak berminat <span class="tabular-nums">({{ $fmt($refusals->count()) }})</span></h2><p class="ui-card-sub">Alasan rumah menolak berlangganan</p></div></div>
                @if ($refusals->isEmpty())
                    <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada rumah yang dicatat tidak berminat.</p>
                @else
                    <div class="ui-table-wrap max-h-[360px]!">
                        <table class="ui-table ui-table-compact">
                            <thead><tr><th>Tanggal</th><th>Sales</th><th>ODP · rumah</th><th>Alasan</th></tr></thead>
                            <tbody>
                                @foreach ($refusals as ['house' => $h, 'attendance' => $a, 'kode' => $kode, 'no' => $no])
                                    <tr>
                                        <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('d M') }}</td>
                                        <td class="whitespace-nowrap">{{ $a->nama_sales }}</td>
                                        <td class="whitespace-nowrap"><span class="mono">{{ $kode }}</span> · Rumah {{ $no }}</td>
                                        <td class="min-w-48">{{ $h->alasan }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Tidak berkunjung ODP --}}
            <section class="ui-card" aria-labelledby="overviewSkipped">
                <div class="ui-card-head"><div><h2 id="overviewSkipped" class="ui-card-title">Tidak berkunjung ODP <span class="tabular-nums">({{ $fmt($skipped->count()) }})</span></h2><p class="ui-card-sub">Alasan sales tidak mengunjungi ODP hari itu</p></div></div>
                @if ($skipped->isEmpty())
                    <p class="ui-card-body text-[11.5px] text-slate-muted">Semua sales yang hadir mengunjungi ODP, atau belum ada alasan yang dicatat.</p>
                @else
                    <div class="ui-table-wrap max-h-[360px]!">
                        <table class="ui-table ui-table-compact">
                            <thead><tr><th>Tanggal</th><th>Sales</th><th>Alasan</th></tr></thead>
                            <tbody>
                                @foreach ($skipped as $a)
                                    <tr>
                                        <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('d M') }}</td>
                                        <td class="whitespace-nowrap">{{ $a->nama_sales }}</td>
                                        <td class="min-w-48">{{ $a->odp_skip_reason }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
    <div class="pointer-events-none fixed z-50 hidden min-w-32 rounded-md border border-slate-edge bg-surface px-2.5 py-1.5 text-[11px] shadow-lg" data-chart-tip role="tooltip"></div>
</x-layouts.app>
