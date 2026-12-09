@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    // Warna titik mengikuti arti warna status: hijau sesuai rencana, kuning di luar rencana (perlu dicek), merah belum, abu dibatalkan.
    $dots = ['visited' => 'bg-hadir-green', 'extra' => 'bg-telat-amber', 'missed' => 'bg-belum-red', 'removed' => 'bg-slate-faint'];
    $planRate = $stats['plan'] ? round($stats['visited'] / $stats['plan'] * 100) : 0;
@endphp
<x-layouts.app title="Peta Plan vs Aktual ODP" breadcrumb="Data Harian">
    <section class="ui-card" aria-labelledby="odpMapTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="odpMapTitle" class="ui-card-title">{{ $date->translatedFormat('l, d F Y') }}</h2>
                <p class="ui-card-sub">{{ $scoped ? 'Sales di bawah PIC '.auth()->user()->picName() : 'Semua sales' }} · ODP plan dan aktual dari riwayat absensi</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('attendance.index', ['date' => $date->toDateString()]) }}" class="ui-btn ui-btn-touch">Attendance Harian</a>
                @include('attendance._date-filter')
            </div>
        </div>
        <dl class="grid grid-cols-2 divide-x divide-y divide-slate-divider sm:grid-cols-5 sm:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">ODP plan</dt><dd class="ui-stat-value">{{ $fmt($stats['plan']) }}</dd><dd class="ui-stat-sub">dipilih saat clock-in</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Plan dikunjungi</dt><dd class="ui-stat-value text-hadir-green">{{ $fmt($stats['visited']) }}</dd><dd class="ui-stat-sub tabular-nums">{{ $planRate }}% dari plan</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Tambahan</dt><dd class="ui-stat-value {{ $stats['extra'] ? 'text-telat-amber' : '' }}">{{ $fmt($stats['extra']) }}</dd><dd class="ui-stat-sub">dikunjungi di luar plan</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Belum dikunjungi</dt><dd class="ui-stat-value {{ $stats['missed'] ? 'text-belum-red' : '' }}">{{ $fmt($stats['missed']) }}</dd><dd class="ui-stat-sub">tanpa evidence</dd></div>
            <div class="ui-stat col-span-2 sm:col-span-1"><dt class="ui-stat-label">Rumah</dt><dd class="ui-stat-value">{{ $fmt($stats['rumah']) }}</dd><dd class="ui-stat-sub">dicatat di sekitar ODP</dd></div>
        </dl>
    </section>

    @if ($sales->isEmpty())
        <section class="ui-card"><p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada sales dengan rencana kunjungan ODP pada tanggal ini.</p></section>
    @else
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-[320px_minmax(0,1fr)]" data-odp-plan-map data-selected="{{ $selected }}">
            <section class="ui-card flex min-h-0 flex-col" aria-labelledby="planSalesTitle">
                <div class="ui-card-head">
                    <h2 id="planSalesTitle" class="ui-card-title">Sales ({{ $sales->count() }})</h2>
                    <button type="button" class="ui-btn ui-btn-touch" data-plan-all aria-pressed="true">Semua sales</button>
                </div>
                <div class="border-b border-slate-divider p-2">
                    <label for="planSearch" class="sr-only">Cari sales</label>
                    <input id="planSearch" type="search" class="ui-input max-md:h-11 max-md:text-[14px]" placeholder="Cari nama atau stasiun" data-plan-search>
                </div>
                <ul class="max-h-[320px] divide-y divide-slate-divider overflow-y-auto lg:max-h-[calc(100vh-330px)]">
                    @foreach ($sales as $s)
                        <li data-plan-item data-search="{{ mb_strtolower($s['nama'].' '.$s['username'].' '.$s['stasiun']) }}">
                            <button type="button" class="block w-full px-3 py-2 text-left hover:bg-page-ground aria-pressed:bg-sky-wash" data-plan-pick="{{ $s['id'] }}" aria-pressed="false">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="truncate text-[12px] font-semibold text-ink">{{ $s['nama'] }}</span>
                                    @if ($s['skip'])<span class="ui-badge ui-badge-telat" title="{{ $s['skip'] }}">Tidak berkunjung</span>@endif
                                </span>
                                <span class="mt-0.5 block truncate text-[10.5px] text-slate-muted">{{ $s['stasiun'] ?: '-' }}</span>
                                <span class="mt-0.5 block text-[10.5px] tabular-nums text-slate-muted">
                                    Plan {{ $s['plan'] }} · <span class="text-hadir-green">dikunjungi {{ $s['counts']['visited'] }}</span>
                                    @if ($s['counts']['extra']) · <span class="text-telat-amber">tambahan {{ $s['counts']['extra'] }}</span>@endif
                                    @if ($s['counts']['missed']) · <span class="text-belum-red">belum {{ $s['counts']['missed'] }}</span>@endif
                                    @if ($s['rumah']) · rumah {{ $s['rumah'] }}@endif
                                </span>
                            </button>
                        </li>
                    @endforeach
                    <li class="px-3 py-3 text-[11.5px] text-slate-muted" data-plan-empty hidden>Tidak ada sales yang cocok.</li>
                </ul>
            </section>

            <section class="ui-card" aria-label="Peta plan dan aktual ODP">
                <div class="flex flex-wrap gap-1.5 border-b border-slate-divider p-2" aria-label="Tampilkan titik">
                    @foreach ($categories as $key => $label)
                        <label class="ui-map-check">
                            <input type="checkbox" value="{{ $key }}" class="ui-check" checked data-plan-category>
                            <i class="inline-block size-2.5 shrink-0 rounded-full {{ $dots[$key] }}" aria-hidden="true"></i>
                            <span>{{ $label }}</span>
                            <span class="font-normal text-slate-muted tabular-nums" data-plan-count="{{ $key }}">0</span>
                        </label>
                    @endforeach
                    {{-- Titik rumah: lebih kecil dan bertepi gelap supaya beda dari titik ODP. Isi warna mengikuti hasil. --}}
                    <label class="ui-map-check">
                        <input type="checkbox" value="house" class="ui-check" checked data-plan-houses>
                        <i class="inline-block size-2.5 shrink-0 rounded-full border-2 border-ink bg-surface" aria-hidden="true"></i>
                        <span>Rumah</span>
                        <span class="font-normal text-slate-muted tabular-nums" data-plan-count="house">0</span>
                    </label>
                </div>
                <div id="odpPlanMap" class="isolate z-0 h-[380px] w-full lg:h-[calc(100vh-330px)]" role="application" aria-label="Peta ODP plan dan aktual"></div>
                <p class="border-t border-slate-divider px-3 py-2 text-[10.5px] text-slate-muted">
                    Titik besar di posisi ODP. Titik kecil bertepi gelap adalah rumah, di posisi GPS sales saat rumah dicatat, dengan garis lurus dari ODP-nya: hijau HC, biru WO, merah ditolak.
                    Pilih satu sales untuk melihat juga lokasi saat evidence dikirim (titik hitam kecil dengan garis putus-putus ke ODP-nya).
                    @if ($stats['unlocated']) <span class="text-telat-amber">{{ $fmt($stats['unlocated']) }} ODP tanpa koordinat tidak tampil di peta.</span>@endif
                    @if ($stats['rumah_tanpa_lokasi']) <span class="text-telat-amber">{{ $fmt($stats['rumah_tanpa_lokasi']) }} rumah dicatat sebelum ada lokasi GPS, jadi tidak tampil di peta.</span>@endif
                </p>
                <div class="border-t border-slate-divider p-3 text-[11.5px]" data-plan-detail aria-live="polite">
                    <p class="text-slate-muted">Pilih sales di daftar untuk melihat perbandingan plan dan aktualnya.</p>
                </div>
            </section>
        </div>

        <script type="application/json" id="odpPlanData">@json(['points' => $points, 'houses' => $houses, 'sales' => $sales], JSON_HEX_TAG | JSON_HEX_AMP)</script>
    @endif
</x-layouts.app>
