@php $fmt = fn ($n) => number_format($n, 0, ',', '.'); @endphp
<x-layouts.app title="Peta Rute" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="petaTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="petaTitle" class="ui-card-title">{{ $date->translatedFormat('l, d F Y') }}</h2>
                <p class="ui-card-sub">{{ $scoped ? 'Sales di bawah PIC '.auth()->user()->picName() : 'Semua sales' }} · rute dari titik GPS yang dikirim HP</p>
            </div>
            @include('attendance._date-filter')
        </div>
        <dl class="grid grid-cols-2 divide-x divide-y divide-slate-divider sm:grid-cols-4 sm:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">Aktif</dt><dd class="ui-stat-value text-hadir-green">{{ $fmt($stats['aktif']) }}</dd><dd class="ui-stat-sub">GPS tersambung</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Terputus</dt><dd class="ui-stat-value {{ $stats['terputus'] ? 'text-belum-red' : '' }}">{{ $fmt($stats['terputus']) }}</dd><dd class="ui-stat-sub">perlu dicek</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Selesai</dt><dd class="ui-stat-value">{{ $fmt($stats['selesai']) }}</dd><dd class="ui-stat-sub">sudah clock-out</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Jarak rute</dt><dd class="ui-stat-value">{{ number_format($stats['km'], 2, ',', '.') }}</dd><dd class="ui-stat-sub">km, semua sales</dd></div>
        </dl>
    </section>

    @if ($tracks->isEmpty())
        <section class="ui-card"><p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada sales yang clock-in pada tanggal ini.</p></section>
    @else
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-[320px_minmax(0,1fr)]" data-route-map>
            <section class="ui-card flex min-h-0 flex-col" aria-labelledby="listTitle">
                <div class="ui-card-head">
                    <h2 id="listTitle" class="ui-card-title">Sales ({{ $tracks->count() }})</h2>
                    <button type="button" class="ui-btn" data-route-all>Lihat semua</button>
                </div>
                <div class="border-b border-slate-divider p-2">
                    <label for="routeSearch" class="sr-only">Cari sales</label>
                    <input id="routeSearch" type="search" class="ui-input" placeholder="Cari nama atau stasiun" data-route-search>
                </div>
                <ul class="max-h-[320px] divide-y divide-slate-divider overflow-y-auto lg:max-h-[calc(100vh-330px)]" data-route-list>
                    @foreach ($tracks as $t)
                        <li data-route-item data-search="{{ mb_strtolower($t['nama'].' '.$t['username'].' '.$t['stasiun']) }}">
                            <button type="button" class="block w-full px-3 py-2 text-left hover:bg-page-ground aria-pressed:bg-sky-wash" data-route-pick="{{ $t['id'] }}" aria-pressed="false">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="truncate text-[12px] font-semibold text-ink">{{ $t['nama'] }}</span>
                                    @if ($t['status'] === 'DISCONNECTED')<span class="ui-badge ui-badge-belum">Terputus</span>
                                    @elseif ($t['status'] === 'COMPLETED')<span class="ui-badge ui-badge-hadir">Selesai</span>
                                    @else<span class="ui-badge ui-badge-sky">Aktif</span>@endif
                                </span>
                                <span class="mt-0.5 block truncate text-[10.5px] text-slate-muted">{{ $t['stasiun'] ?: '-' }} · PIC {{ $t['pic'] }}</span>
                                <span class="mt-0.5 block text-[10.5px] tabular-nums text-slate-muted">{{ $t['jam_in'] ?? '--:--' }} - {{ $t['jam_out'] ?? '--:--' }} · {{ number_format($t['km'], 2, ',', '.') }} km · {{ $t['titik'] }} titik</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="ui-card" aria-label="Peta rute">
                <div id="routeMap" class="h-[380px] w-full rounded-t-[10px] lg:h-[calc(100vh-300px)]" role="application" aria-label="Peta rute sales"></div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-divider px-3 py-2 text-[10.5px] text-slate-muted" aria-label="Keterangan penanda">
                    <span><i class="mr-1 inline-block size-2.5 rounded-full bg-hadir-green align-middle"></i>Clock-in</span>
                    <span><i class="mr-1 inline-block size-2.5 rounded-full bg-ink align-middle"></i>Clock-out</span>
                    <span><i class="mr-1 inline-block size-2.5 rounded-full bg-belum-red align-middle"></i>GPS terputus</span>
                    <span><i class="mr-1 inline-block size-2.5 rounded-full bg-telat-amber align-middle"></i>GPS tersambung kembali</span>
                    <span><i class="mr-1 inline-block size-2.5 rounded-full bg-sky-action align-middle"></i>Posisi terakhir</span>
                </div>
                <div class="border-t border-slate-divider p-3 text-[11.5px]" data-route-detail aria-live="polite">
                    <p class="text-slate-muted">Pilih sales di daftar untuk melihat detail rutenya.</p>
                </div>
            </section>
            <script type="application/json" id="routeData">@json($tracks, JSON_HEX_TAG | JSON_HEX_AMP)</script>
        </div>
    @endif
</x-layouts.app>
