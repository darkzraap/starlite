@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    // Warna cerah khusus titik peta ini (permintaan pengguna), berbeda dengan badge di tabel ODP Track.
    $colors = ['Terisi' => 'bg-map-terisi', 'Kosong' => 'bg-map-kosong', 'Isolir' => 'bg-map-isolir', 'Dismantle' => 'bg-map-dismantle'];
    $filtered = $station || ! $allStatuses;
    // Sales dengan satu stasiun bertugas tidak perlu pilihan stasiun.
    $showStationPicker = ! $isSales || $stations->count() > 1;
@endphp
<x-layouts.app title="ODP Maps" breadcrumb="Jaringan">
    <div class="ui-fullmap">
        <div id="odpMap" class="isolate z-0 size-full bg-page-ground" role="application" aria-label="Peta titik ODP"></div>

        {{-- Filter melayang di atas peta. --}}
        <section class="ui-map-float top-2 right-2 left-2 p-2 md:right-auto md:w-[400px]" aria-label="Filter peta ODP" data-map-filter>
            <form method="GET" class="space-y-2">
                {{-- Penanda form sudah dikirim, supaya "tidak ada yang dicentang" tidak dibaca sebagai "semua". --}}
                <input type="hidden" name="f" value="1">
                <div class="flex items-center gap-1.5">
                    @if ($showStationPicker)
                        <label for="station" class="sr-only">Stasiun</label>
                        <select id="station" name="station" class="ui-input min-w-0 flex-1 max-md:h-11 max-md:text-[14px]" onchange="this.form.requestSubmit()">
                            <option value="">{{ $isSales ? 'Semua stasiun bertugas' : 'Semua stasiun' }}</option>
                            @foreach ($stations as $option)
                                <option value="{{ $option->id }}" @selected($station?->is($option))>{{ $option->nama }}{{ $option->kota ? " ({$option->kota})" : '' }}</option>
                            @endforeach
                        </select>
                    @else
                        <p class="min-w-0 flex-1 truncate px-1 text-[12px]">
                            <span class="text-slate-muted">Stasiun bertugas:</span>
                            <b class="text-ink">{{ $stations->first()?->nama ?? '-' }}</b>
                        </p>
                    @endif
                    <button type="button" class="ui-btn ui-btn-touch shrink-0" data-locate aria-label="Pusatkan peta ke lokasi saya" title="Pusatkan peta ke lokasi saya">
                        <i class="fa-solid fa-location-crosshairs text-[12px]" aria-hidden="true"></i><span class="max-sm:sr-only">Lokasi saya</span>
                    </button>
                    <noscript><button type="submit" class="ui-btn ui-btn-touch">Tampilkan</button></noscript>
                    @if ($filtered)
                        <a href="{{ route('odp-maps.index') }}" class="ui-btn ui-btn-touch shrink-0">Reset</a>
                    @endif
                </div>
                <p class="px-1 text-[10.5px] text-belum-red" data-locate-message role="status" hidden></p>
                {{-- Cari kode ODP di titik yang sedang tampil. Tanpa name, jadi tidak ikut terkirim bersama filter. --}}
                <div class="relative" data-odp-search>
                    <label for="odpSearch" class="sr-only">Cari kode ODP</label>
                    <input id="odpSearch" type="search" class="ui-input mono max-md:h-11 max-md:text-[14px]" placeholder="Cari kode ODP, contoh ODP-S05-12-3"
                           autocomplete="off" enterkeyhint="search" role="combobox" aria-expanded="false" aria-controls="odpSearchList" aria-autocomplete="list">
                    <ul id="odpSearchList" class="mt-1 max-h-48 overflow-y-auto rounded-md border border-slate-edge bg-surface" role="listbox" aria-label="Hasil pencarian ODP" hidden></ul>
                    <p class="mt-1 px-1 text-[10.5px] text-slate-muted" data-odp-search-message role="status" hidden></p>
                </div>
                {{-- Cari posisi bebas, tidak harus ODP. Tanpa name, jadi tidak ikut terkirim bersama filter. --}}
                <div data-coordinate-search>
                    <div class="flex items-center gap-1.5">
                        <label for="coordLat" class="sr-only">Latitude</label>
                        <input id="coordLat" type="text" class="ui-input mono min-w-0 flex-1 max-md:h-11 max-md:text-[14px]" placeholder="Latitude" autocomplete="off" enterkeyhint="search">
                        <label for="coordLng" class="sr-only">Longitude</label>
                        <input id="coordLng" type="text" class="ui-input mono min-w-0 flex-1 max-md:h-11 max-md:text-[14px]" placeholder="Longitude" autocomplete="off" enterkeyhint="search">
                        <button type="button" class="ui-btn ui-btn-touch shrink-0" data-coordinate-go>Cari posisi</button>
                        <button type="button" class="ui-btn ui-btn-touch shrink-0" data-coordinate-clear hidden>Hapus</button>
                    </div>
                    <p class="mt-1 px-1 text-[10.5px] text-belum-red" data-coordinate-message role="status" hidden></p>
                </div>
                <fieldset>
                    <legend class="mb-1 px-1 text-[10.5px] text-slate-muted">Tampilkan port berstatus yang dicentang. Angka: jumlah port.</legend>
                    <div class="grid grid-cols-2 gap-1.5">
                        @foreach ($colors as $name => $class)
                            <label class="ui-map-check">
                                <input type="checkbox" name="status[]" value="{{ $name }}" class="ui-check" @checked(in_array($name, $statuses, true)) onchange="this.form.requestSubmit()">
                                <i class="inline-block size-2.5 shrink-0 rounded-full {{ $class }}" aria-hidden="true"></i>
                                <span class="min-w-0 flex-1 truncate">{{ $name }}</span>
                                <span class="font-normal text-slate-muted tabular-nums">{{ $fmt($statusPorts[$name]) }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </form>
        </section>

        {{-- Ringkasan melayang di bawah, bisa dibuka untuk melihat total port. --}}
        <details class="ui-map-float group right-2 bottom-6 left-2 md:right-auto md:bottom-3 md:w-[400px]">
            <summary class="flex min-h-11 cursor-pointer list-none items-center gap-3 px-3 py-2 text-[11.5px] md:min-h-0 [&::-webkit-details-marker]:hidden">
                @if ($totals['odp'] === 0)
                    <span class="flex-1 text-slate-muted">
                        @if ($isSales && ! $clockedIn)
                            Clock-in dulu. Peta menampilkan ODP di stasiun tempat kamu bertugas hari ini.
                        @elseif ($isSales && $stations->isEmpty())
                            Belum ada data ODP di stasiun tempat kamu bertugas hari ini.
                        @elseif ($filtered)
                            Tidak ada ODP yang cocok dengan filter ini.
                        @else
                            Belum ada data ODP. Isi lewat menu ODP Track.
                        @endif
                    </span>
                @else
                    <span class="flex flex-1 flex-wrap gap-x-3 gap-y-0.5 tabular-nums">
                        <span><b class="text-ink">{{ $fmt($totals['odp']) }}</b> ODP</span>
                        <span><b class="text-ink">{{ $fmt($totals['located']) }}</b> di peta</span>
                        <span class="{{ $totals['unlocated'] ? 'text-telat-amber' : '' }}"><b>{{ $fmt($totals['unlocated']) }}</b> tanpa koordinat</span>
                    </span>
                @endif
                <span class="shrink-0 font-semibold text-sky-action-deep group-open:hidden">Detail</span>
                <span class="hidden shrink-0 font-semibold text-sky-action-deep group-open:inline">Tutup</span>
            </summary>
            <dl class="grid grid-cols-3 gap-px border-t border-slate-divider bg-slate-divider [&>div]:bg-surface">
                <div class="ui-stat"><dt class="ui-stat-label">ODP</dt><dd class="ui-stat-value">{{ $fmt($totals['odp']) }}</dd><dd class="ui-stat-sub">sesuai filter</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Ada koordinat</dt><dd class="ui-stat-value">{{ $fmt($totals['located']) }}</dd><dd class="ui-stat-sub">tampil di peta</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Tanpa koordinat</dt><dd class="ui-stat-value {{ $totals['unlocated'] ? 'text-telat-amber' : '' }}">{{ $fmt($totals['unlocated']) }}</dd><dd class="ui-stat-sub">tidak tampil</dd></div>
                @foreach ($totals['ports'] as $name => $total)
                    <div class="ui-stat">
                        <dt class="ui-stat-label"><i class="mr-1 inline-block size-2 rounded-full align-[1px] {{ $colors[$name] }}" aria-hidden="true"></i>{{ $name }}</dt>
                        @if (in_array($name, $statuses, true))
                            <dd class="ui-stat-value">{{ $fmt($total) }}</dd><dd class="ui-stat-sub">port</dd>
                        @else
                            <dd class="ui-stat-value text-slate-faint">-</dd><dd class="ui-stat-sub">tidak dicentang</dd>
                        @endif
                    </div>
                @endforeach
                <div class="ui-stat col-span-2"><dt class="ui-stat-label">Total port</dt><dd class="ui-stat-value">{{ $fmt($totals['port']) }}</dd><dd class="ui-stat-sub">{{ $allStatuses ? '' : 'status dicentang, ' }}di {{ $fmt($totals['odp']) }} ODP</dd></div>
            </dl>
            <p class="border-t border-slate-divider px-3 py-2 text-[10.5px] text-slate-muted">Titik dibagi warna sesuai jumlah port tiap status yang dicentang. Klik titik untuk melihat semua port-nya.</p>
        </details>

        <script type="application/json" id="odpMapData" data-statuses='@json($statuses)'>@json($points, JSON_HEX_TAG | JSON_HEX_AMP)</script>
    </div>
</x-layouts.app>
