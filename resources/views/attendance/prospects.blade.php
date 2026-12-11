@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $keep = request()->except('page');
    // Label jarak hari ke tanggal visit kembali, dihitung dari hari ini (WIB).
    $revisitLabel = function (?\Carbon\CarbonInterface $date) use ($today): array {
        if (! $date) {
            return ['Belum dijadwalkan', ''];
        }
        $days = (int) $today->diffInDays($date->toImmutable()->startOfDay(), false);

        return match (true) {
            $days === 0 => ['Hari ini', 'ui-badge-telat'],
            $days === 1 => ['Besok', ''],
            $days > 1 => [$days.' hari lagi', ''],
            default => ['Terlewat '.abs($days).' hari', 'ui-badge-belum'],
        };
    };
@endphp
<x-layouts.app title="Prospek Rumah" breadcrumb="Histori ODP & Rumah">
    <section class="ui-card" aria-labelledby="prospectTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 id="prospectTitle" class="ui-card-title">Prospek rumah</h2>
                <p class="ui-card-sub">Rumah yang menolak tetapi masih mungkin berlangganan, diurutkan dari visit kembali terdekat{{ $scoped ? ' · sales di bawah PIC '.auth()->user()->picName() : '' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <label for="dari" class="sr-only">Dari tanggal</label>
                <input id="dari" name="dari" type="date" value="{{ $from }}" class="ui-input w-auto! tabular-nums">
                <span class="text-slate-muted" aria-hidden="true">s/d</span>
                <label for="sampai" class="sr-only">Sampai tanggal</label>
                <input id="sampai" name="sampai" type="date" value="{{ $to }}" class="ui-input w-auto! tabular-nums">
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input w-52" placeholder="Nama, no HP, alamat, ODP, sales">
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Tampilkan</button>
                @if ($keep)<a href="{{ route('attendance.prospects') }}" class="ui-btn ui-btn-touch">Reset</a>@endif
            </div>
        </form>
        {{-- Jadwal visit kembali: terdekat dulu. --}}
        <div class="border-b border-slate-divider px-3 py-2.5">
            @if ($next)
                <div class="ui-note" role="status">
                    <p>
                        <strong>Visit kembali terdekat: {{ $next['date']->translatedFormat('l, d M Y') }}</strong>
                        ({{ strtolower($revisitLabel($next['date'])[0]) }}) ·
                        <span class="tabular-nums">{{ $next['rows']->count() }}</span> prospek:
                        {{ $next['rows']->take(5)->map(fn ($r) => $r->nama.' ('.$r->nama_sales.')')->implode(', ') }}{{ $next['rows']->count() > 5 ? ', dan lainnya' : '' }}
                    </p>
                </div>
            @else
                <p class="text-[11.5px] text-slate-muted">Belum ada prospek dengan jadwal visit kembali mulai hari ini.</p>
            @endif
            <nav class="-mx-1 mt-2 flex max-w-full gap-1.5 overflow-x-auto px-1" aria-label="Jadwal visit kembali">
                @foreach (\App\Http\Controllers\ProspectController::SCHEDULES as $key => $pill)
                    <a href="{{ route('attendance.prospects', array_filter([...request()->except(['page', 'jadwal']), 'jadwal' => $key === 'semua' ? null : $key])) }}"
                       class="ui-pill {{ $schedule === $key ? 'ui-pill-active' : '' }}" @if ($schedule === $key) aria-current="true" @endif>
                        {{ $pill }} <span class="ui-pill-count">{{ $fmt($scheduleCounts[$key]) }}</span>
                    </a>
                @endforeach
            </nav>
            <nav class="-mx-1 mt-1.5 flex max-w-full gap-1.5 overflow-x-auto px-1" aria-label="Status follow up">
                @foreach (\App\Http\Controllers\ProspectController::FOLLOW_UPS as $key => $pill)
                    <a href="{{ route('attendance.prospects', array_filter([...request()->except(['page', 'fu']), 'fu' => $key === 'semua' ? null : $key])) }}"
                       class="ui-pill {{ $followUp === $key ? 'ui-pill-active' : '' }}" @if ($followUp === $key) aria-current="true" @endif>
                        {{ $pill }} <span class="ui-pill-count">{{ $fmt($followUpCounts[$key]) }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
        <dl class="grid grid-cols-2 divide-x divide-y divide-slate-divider border-b border-slate-divider lg:grid-cols-4 lg:divide-y-0">
            <div class="ui-stat"><dt class="ui-stat-label">Prospek</dt><dd class="ui-stat-value">{{ $fmt($summary['prospek']) }}</dd><dd class="ui-stat-sub">rumah bisa dihubungi lagi</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Sales</dt><dd class="ui-stat-value">{{ $fmt($summary['sales']) }}</dd><dd class="ui-stat-sub">yang mencatat prospek</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">ODP</dt><dd class="ui-stat-value">{{ $fmt($summary['odp']) }}</dd><dd class="ui-stat-sub">kunjungan ODP dengan prospek</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Punya titik lokasi</dt><dd class="ui-stat-value">{{ $fmt($summary['berlokasi']) }}</dd><dd class="ui-stat-sub">sisanya dicatat sebelum ada GPS rumah</dd></div>
        </dl>

        @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $keep ? 'Tidak ada prospek yang cocok dengan filter ini.' : 'Belum ada rumah yang dicatat sebagai Ditolak · Prospek.' }}</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="kembali" data-filter-label="Tanggal visit kembali (contoh 10/12/2026)">Visit kembali</th>
                            <th data-filter="prospek" data-filter-label="Nama atau alamat prospek">Prospek</th>
                            <th data-filter="no_hp" data-filter-label="No HP">No HP</th>
                            <th data-filter="catatan">Catatan</th>
                            <th>Follow up</th>
                            <th data-filter="odp" data-filter-label="Kode ODP atau stasiun">ODP</th>
                            <th data-filter="sales">Sales</th>
                            <th data-filter="tanggal" data-filter-label="Tanggal dicatat (contoh 07/12/2026)">Dicatat</th>
                            <th>Lokasi rumah</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $rows, 'colspan' => 9])
                        @foreach ($rows as $house)
                            @php
                                $tanggal = \Carbon\CarbonImmutable::parse($house->tanggal);
                                $tz = \App\Support\Timezone::forProvinsi($house->provinsi);
                                $wa = $house->whatsappUrl();
                                [$revisitText, $revisitTone] = $revisitLabel($house->tanggal_kembali);
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">
                                    @if ($house->tanggal_kembali)
                                        <span class="block font-semibold text-ink">{{ $house->tanggal_kembali->translatedFormat('D, d M Y') }}</span>
                                    @endif
                                    <span class="ui-badge {{ $revisitTone }} mt-0.5">{{ $revisitText }}</span>
                                </td>
                                <td class="min-w-[180px]">
                                    <span class="block font-semibold text-ink">{{ $house->nama ?: '-' }}</span>
                                    <span class="block max-w-[280px] text-[10.5px] text-slate-muted">{{ $house->alamat }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="mono block font-semibold text-ink">{{ $house->no_hp ?: '-' }}</span>
                                    @if ($house->no_hp)
                                        <span class="mt-0.5 flex gap-1">
                                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $house->no_hp) }}" class="ui-btn h-6! px-2! text-[10.5px]!">Telepon</a>
                                            @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="ui-btn h-6! px-2! text-[10.5px]!">WhatsApp</a>@endif
                                        </span>
                                    @endif
                                </td>
                                <td class="min-w-[160px] max-w-[280px] text-slate-body">{{ $house->catatan ?: '-' }}</td>
                                <td class="min-w-[160px] max-w-[280px]">
                                    @if ($house->followed_up_at)
                                        <span class="ui-badge ui-badge-hadir">Sudah di-follow up</span>
                                        <span class="mt-0.5 block text-[10.5px] tabular-nums text-slate-muted">{{ $house->followed_up_at->timezone($tz['tz'])->translatedFormat('d M Y, H:i') }} {{ $tz['label'] }}</span>
                                        <span class="block text-slate-body">{{ $house->followup_note ?: 'Tanpa catatan' }}</span>
                                    @else
                                        <span class="ui-badge">Belum</span>
                                    @endif
                                </td>                                <td class="whitespace-nowrap">
                                    <span class="mono block font-semibold text-ink">{{ $house->kode }}</span>
                                    <span class="text-[10.5px] text-slate-muted">Rumah <span class="tabular-nums">{{ $house->nomor }}</span>{{ $house->odp_stasiun ? ' · '.$house->odp_stasiun : '' }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="block font-semibold text-ink">{{ $house->nama_sales }}</span>
                                    <span class="mono text-[10.5px] text-slate-muted">{{ $house->username }}</span>
                                </td>
                                <td class="whitespace-nowrap tabular-nums">
                                    <span class="block">{{ $tanggal->translatedFormat('d M Y') }}</span>
                                    <span class="text-[10.5px] text-slate-muted">{{ $house->created_at?->timezone($tz['tz'])->format('H:i') }} {{ $tz['label'] }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($house->lat !== null && $house->lng !== null)
                                        <span class="flex gap-1">
                                            <a href="https://www.google.com/maps?q={{ $house->lat }},{{ $house->lng }}" target="_blank" rel="noopener" class="ui-btn h-6! px-2! text-[10.5px]!">Google Maps</a>
                                            <a href="{{ route('attendance.odp-map', ['date' => $tanggal->toDateString(), 'sales' => $house->username]) }}" class="ui-btn h-6! px-2! text-[10.5px]!">Lihat di peta</a>
                                        </span>
                                        <span class="mt-0.5 block text-[10.5px] tabular-nums text-slate-muted">{{ collect([$house->jarak_m !== null ? $house->jarak_m.' m dari ODP' : null, $house->akurasi_m !== null ? 'akurasi ±'.$house->akurasi_m.' m' : null])->filter()->implode(' · ') }}</span>
                                    @else
                                        <span class="text-[10.5px] text-slate-muted">Belum ada titik</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>
</x-layouts.app>
