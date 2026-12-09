@php
    use App\Support\GajiCalculator as G;
    use App\Support\WhatsAppReport;
    $rp = fn ($n) => G::rupiah($n);
    // Baris total mengikuti filter kolom; jumlah PIC di kepala kartu tetap semua PIC.
    $sum = fn (string $key) => $filteredPics->sum($key);
    $totalSales = $sum('total');
    $totalHadir = $sum('hadir');
    $rateTotal = $totalSales ? (int) round($totalHadir / $totalSales * 100) : 0;
    $rateClass = fn (int $r) => $r >= 80 ? 'text-hadir-green' : ($r >= 50 ? 'text-sky-action-deep' : 'text-belum-red');
@endphp
<x-layouts.app title="Statistik PIC" breadcrumb="Data Harian">
    <section class="ui-card" aria-labelledby="picTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="picTitle" class="ui-card-title">Statistik kehadiran per PIC</h2>
                <p class="ui-card-sub">Kehadiran {{ $date->translatedFormat('d F Y') }} · HC dan gaji {{ $monthLabel }} (berjalan) · {{ $allPics->count() }} PIC</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @include('attendance._date-filter')
                <button type="button" class="ui-btn ui-btn-touch" data-copy="{{ WhatsAppReport::picStats($filteredPics, $date) }}" title="Salin ringkasan PIC yang tampil (ikut filter kolom)" @disabled($filteredPics->isEmpty())>Salin WhatsApp</button>
            </div>
        </div>

        @if ($pics->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada data sales dan PIC.</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="pic">PIC</th><th data-filter="sales" class="num">Sales</th><th data-filter="hadir" class="num">Hadir</th><th data-filter="izin" class="num">Izin</th><th data-filter="belum" class="num">Belum</th>
                            <th data-filter="tepat" class="num">Tepat</th><th data-filter="telat" class="num">Telat</th><th data-filter="pulang" class="num">Clock-out</th><th data-filter="hadir_pct" class="num">Hadir %</th>
                            <th data-filter="hc_hari" class="num">HC hari ini</th><th data-filter="hc_bulan" class="num">HC bulan ini</th><th data-filter="gaji" class="num">Total gaji</th><th><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $pics, 'colspan' => 13])
                        @foreach ($pics as $i => $p)
                            <tr>
                                <td class="whitespace-nowrap font-semibold text-ink">{{ $p['pic'] }}</td>
                                <td class="num">{{ $p['total'] }}</td>
                                <td class="num font-semibold text-hadir-green">{{ $p['hadir'] }}</td>
                                <td class="num {{ $p['izin'] ? 'font-semibold text-izin-violet' : 'text-slate-faint' }}">{{ $p['izin'] }}</td>
                                <td class="num {{ $p['belum'] ? 'font-semibold text-belum-red' : 'text-slate-faint' }}">{{ $p['belum'] }}</td>
                                <td class="num">{{ $p['tepat'] }}</td>
                                <td class="num {{ $p['telat'] ? 'font-semibold text-telat-amber' : 'text-slate-faint' }}">{{ $p['telat'] }}</td>
                                <td class="num">{{ $p['pulang'] }}</td>
                                <td class="num font-bold {{ $rateClass($p['rate']) }}">{{ $p['rate'] }}%</td>
                                <td class="num">{{ $p['hc_hari'] }}</td>
                                <td class="num font-semibold text-ink">{{ $p['hc_bulan'] }}</td>
                                <td class="num whitespace-nowrap font-semibold text-ink">{{ $rp($p['gaji']) }}</td>
                                <td class="whitespace-nowrap text-right"><button type="button" class="ui-btn" data-dialog-open="picDetail{{ $i }}">Detail sales</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-page-ground font-bold text-ink">
                            <td class="border-t border-slate-edge px-3 py-2 text-[11.5px]">{{ \App\Support\ColumnFilter::active() ? 'Total hasil filter' : 'Semua PIC' }}</td>
                            @foreach (['total', 'hadir', 'izin', 'belum', 'tepat', 'telat', 'pulang'] as $key)
                                <td class="num border-t border-slate-edge px-3 py-2 text-[11.5px] tabular-nums">{{ $sum($key) }}</td>
                            @endforeach
                            <td class="num border-t border-slate-edge px-3 py-2 text-[11.5px] tabular-nums {{ $rateClass($rateTotal) }}">{{ $rateTotal }}%</td>
                            <td class="num border-t border-slate-edge px-3 py-2 text-[11.5px] tabular-nums">{{ $sum('hc_hari') }}</td>
                            <td class="num border-t border-slate-edge px-3 py-2 text-[11.5px] tabular-nums">{{ $sum('hc_bulan') }}</td>
                            <td class="num whitespace-nowrap border-t border-slate-edge px-3 py-2 text-[11.5px] tabular-nums">{{ $rp($sum('gaji')) }}</td>
                            <td class="border-t border-slate-edge"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            {{ $pics->links() }}
        @endif
    </section>

    {{-- Pop up detail sales per PIC --}}
    @foreach ($pics as $i => $p)
        <dialog id="picDetail{{ $i }}" class="ui-sheet md:w-[min(680px,100vw)]" aria-labelledby="picDetailTitle{{ $i }}">
            <div class="ui-sheet-head">
                <div class="min-w-0">
                    <h2 id="picDetailTitle{{ $i }}" class="ui-card-title truncate">{{ $p['pic'] === 'Tanpa PIC' ? 'Sales tanpa PIC' : 'Sales PIC '.$p['pic'] }}</h2>
                    <p class="ui-card-sub">{{ $date->translatedFormat('d M Y') }} · HC bulan {{ $monthLabel }} · {{ $p['total'] }} sales</p>
                </div>
                <div class="flex shrink-0 gap-1.5">
                    <button type="button" class="ui-btn ui-btn-primary ui-btn-touch" data-copy="{{ WhatsAppReport::picDetail($p, $date) }}">Salin ke WhatsApp</button>
                    <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
                </div>
            </div>
            <div class="ui-table-wrap max-h-[60dvh]!">
                <table class="ui-table">
                    <thead><tr><th>Sales</th><th class="num">Hari ini</th><th class="num">Bulan ini</th><th class="num">Target</th><th class="num">Gaji</th></tr></thead>
                    <tbody>
                        @foreach ($p['members'] as $m)
                            <tr>
                                <td class="whitespace-nowrap font-semibold text-ink">{{ $m['nama'] }}</td>
                                <td class="num {{ $m['hc_hari'] ? 'font-semibold text-ink' : 'text-slate-faint' }}">{{ $m['hc_hari'] }}</td>
                                @if ($m['belum_bergabung'])
                                    <td class="num text-slate-faint">-</td><td class="num text-slate-faint">-</td><td class="num text-slate-faint">-</td>
                                @else
                                    <td class="num font-semibold {{ $m['capai'] ? 'text-hadir-green' : 'text-ink' }}">{{ $m['hc_bulan'] }}@if ($m['tier']) <span class="ui-badge ui-badge-izin">T{{ $m['tier'] }}</span>@endif</td>
                                    <td class="num">{{ $m['target'] }}</td>
                                    <td class="num whitespace-nowrap font-semibold text-ink">{{ $rp($m['total']) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </dialog>
    @endforeach
</x-layouts.app>
