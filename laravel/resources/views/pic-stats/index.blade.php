@php
    use App\Support\GajiCalculator as G;
    $rp = fn ($n) => G::rupiah($n);
@endphp
<x-layouts.app title="Statistik PIC" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="picTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="picTitle" class="ui-card-title">Statistik kehadiran per PIC</h2>
                <p class="ui-card-sub">Kehadiran {{ $date->translatedFormat('d F Y') }} · HC dan gaji {{ $monthLabel }} (berjalan) · {{ $pics->count() }} PIC</p>
            </div>
            @include('attendance._date-filter')
        </div>
    </section>

    @if ($pics->isEmpty())
        <section class="ui-card"><p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada data sales dan PIC.</p></section>
    @else
        <div class="grid grid-cols-1 items-start gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($pics as $p)
                <section class="ui-card" aria-label="PIC {{ $p['pic'] }}">
                    <div class="ui-card-head">
                        <h3 class="ui-card-title truncate">{{ $p['pic'] === 'Tanpa PIC' ? 'Tanpa PIC' : 'PIC '.$p['pic'] }}</h3>
                        <span class="text-[12.5px] font-bold tabular-nums {{ $p['rate'] >= 80 ? 'text-hadir-green' : ($p['rate'] >= 50 ? 'text-sky-action-deep' : 'text-belum-red') }}">{{ $p['rate'] }}%</span>
                    </div>
                    <div class="px-3 pt-2">
                        <div class="h-1.5 overflow-hidden rounded-sm bg-slate-divider" role="img" aria-label="Kehadiran {{ $p['rate'] }} persen">
                            <div class="h-full {{ $p['rate'] >= 80 ? 'bg-hadir-green' : ($p['rate'] >= 50 ? 'bg-sky-action' : 'bg-belum-red') }}" style="width: {{ $p['rate'] }}%"></div>
                        </div>
                    </div>
                    <dl class="grid grid-cols-4 divide-x divide-slate-divider text-center">
                        <div class="ui-stat"><dt class="ui-stat-label">Total</dt><dd class="ui-stat-value">{{ $p['total'] }}</dd></div>
                        <div class="ui-stat"><dt class="ui-stat-label">Hadir</dt><dd class="ui-stat-value text-hadir-green">{{ $p['hadir'] }}</dd></div>
                        <div class="ui-stat"><dt class="ui-stat-label">Izin</dt><dd class="ui-stat-value {{ $p['izin'] ? 'text-izin-violet' : '' }}">{{ $p['izin'] }}</dd></div>
                        <div class="ui-stat"><dt class="ui-stat-label">Belum</dt><dd class="ui-stat-value {{ $p['belum'] ? 'text-belum-red' : '' }}">{{ $p['belum'] }}</dd></div>
                    </dl>
                    <p class="flex justify-between border-t border-slate-divider px-3 py-1.5 text-[10.5px] tabular-nums text-slate-muted">
                        <span>Tepat <b class="text-slate-body">{{ $p['tepat'] }}</b> · Telat <b class="text-telat-amber">{{ $p['telat'] }}</b></span>
                        <span>Pulang <b class="text-slate-body">{{ $p['pulang'] }}</b></span>
                    </p>
                    <dl class="grid grid-cols-3 divide-x divide-slate-divider border-t border-slate-divider text-center">
                        <div class="ui-stat"><dt class="ui-stat-label">HC hari ini</dt><dd class="text-[13px] font-bold tabular-nums text-ink">{{ $p['hc_hari'] }}</dd></div>
                        <div class="ui-stat"><dt class="ui-stat-label">HC bulan ini</dt><dd class="text-[13px] font-bold tabular-nums text-ink">{{ $p['hc_bulan'] }}</dd></div>
                        <div class="ui-stat"><dt class="ui-stat-label">Total gaji</dt><dd class="text-[12px] font-bold tabular-nums text-hadir-green">{{ $rp($p['gaji']) }}</dd></div>
                    </dl>
                    <div class="max-h-48 overflow-y-auto border-t border-slate-divider">
                        <table class="ui-table">
                            <thead><tr><th>Sales</th><th class="num">Hari ini</th><th class="num">Bulan / target</th><th class="num">Gaji</th></tr></thead>
                            <tbody>
                                @foreach ($p['members'] as $m)
                                    <tr>
                                        <td class="max-w-[130px] truncate">{{ $m['nama'] }}</td>
                                        <td class="num {{ $m['hc_hari'] ? 'font-semibold text-ink' : 'text-slate-faint' }}">{{ $m['hc_hari'] }}</td>
                                        <td class="num whitespace-nowrap">
                                            @if ($m['belum_bergabung'])-
                                            @else<span class="font-semibold {{ $m['capai'] ? 'text-hadir-green' : 'text-ink' }}">{{ $m['hc_bulan'] }}</span><span class="text-slate-muted">/{{ $m['target'] }}</span>@if ($m['tier']) <span class="ui-badge ui-badge-izin">T{{ $m['tier'] }}</span>@endif
                                            @endif
                                        </td>
                                        <td class="num whitespace-nowrap font-semibold text-ink">{{ $m['belum_bergabung'] ? '-' : $rp($m['total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</x-layouts.app>
