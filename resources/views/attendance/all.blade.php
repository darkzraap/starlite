@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $keep = request()->except('page');
@endphp
<x-layouts.app title="Semua Database Absensi" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="semuaTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div>
                <h2 id="semuaTitle" class="ui-card-title">Seluruh riwayat absensi</h2>
                <p class="ui-card-sub"><span class="tabular-nums">{{ $fmt($rows->total()) }}</span> catatan{{ $scoped ? ' · sales di bawah PIC '.auth()->user()->picName() : '' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <label for="dari" class="sr-only">Dari tanggal</label>
                <input id="dari" name="dari" type="date" value="{{ $from }}" class="ui-input w-auto! tabular-nums">
                <span class="text-slate-muted" aria-hidden="true">s/d</span>
                <label for="sampai" class="sr-only">Sampai tanggal</label>
                <input id="sampai" name="sampai" type="date" value="{{ $to }}" class="ui-input w-auto! tabular-nums">
                <label for="masuk" class="sr-only">Status clock-in</label>
                <select id="masuk" name="masuk" class="ui-input w-auto!">
                    <option value="">Semua clock-in</option>
                    <option value="On Time" @selected($statusIn === 'On Time')>Tepat waktu</option>
                    <option value="Late" @selected($statusIn === 'Late')>Terlambat</option>
                </select>
                <label for="pulang" class="sr-only">Status clock-out</label>
                <select id="pulang" name="pulang" class="ui-input w-auto!">
                    <option value="">Semua clock-out</option>
                    <option value="selesai" @selected($out === 'selesai')>Sudah clock-out</option>
                    <option value="belum" @selected($out === 'belum')>Belum clock-out</option>
                </select>
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input w-44" placeholder="Nama, username, stasiun">
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Tampilkan</button>
                @if ($keep)<a href="{{ route('attendance.all') }}" class="ui-btn ui-btn-touch">Reset</a>@endif
            </div>
        </form>

        @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $keep ? 'Tidak ada absensi yang cocok dengan filter ini.' : 'Belum ada data absensi.' }}</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th data-filter="tanggal" data-filter-label="Tanggal (contoh 07/12/2026)">Tanggal</th><th data-filter="sales">Sales</th><th data-filter="provinsi">Provinsi</th><th data-filter="stasiun">Stasiun dan wilayah</th>
                            <th data-filter="masuk" class="num">Clock-in</th><th data-filter="status">Status</th><th data-filter="pulang" class="num">Clock-out</th>
                            <th data-filter="odp_plan" data-filter-label="Kode ODP plan">ODP plan</th><th data-filter="odp_aktual" data-filter-label="Kode ODP dengan evidence">ODP evidence</th>
                            <th data-filter="target_hc" class="num">Target HC</th><th class="num">Rumah</th><th data-filter="wo" class="num">WO</th><th data-filter="hc" class="num">HC</th><th data-filter="ditolak" data-filter-label="Rumah ditolak" class="num">Ditolak</th>
                            <th>Foto</th><th>Lokasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $rows, 'colspan' => 16])
                        @foreach ($rows as $a)
                            @php $houses = $a->houseCounts(); @endphp
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('d M Y') }}</td>
                                <td class="whitespace-nowrap">
                                    <span class="block font-semibold text-ink">{{ $a->nama_sales }}</span>
                                    <span class="text-[10.5px] text-slate-muted"><span class="mono">{{ $a->username }}</span> · {{ $a->status_sales ?: '-' }}{{ ($picByUsername[strtolower($a->username)] ?? '') ? ' · PIC '.$picByUsername[strtolower($a->username)] : '' }}</span>
                                </td>
                                <td>{{ $a->provinsi ?: '-' }}</td>
                                <td class="min-w-[170px]">
                                    {{ $a->stasiun_in ?: $a->stasiun ?: '-' }}
                                    @if ($a->visit_kemana_in)<span class="block text-[10.5px] text-slate-muted">{{ $a->visit_kemana_in }}</span>@endif
                                </td>
                                <td class="num font-mono">{{ $a->jam_in ? substr($a->jam_in, 0, 5) : '-' }}</td>
                                <td class="whitespace-nowrap">@include('partials.attendance-status', ['a' => $a])</td>
                                <td class="num font-mono">@include('partials.jam-out', ['a' => $a])</td>
                                <td class="min-w-[130px]">@include('attendance._odp-list', ['visits' => $a->odpPlan(), 'photos' => false])</td>
                                <td class="min-w-[130px]">@include('attendance._odp-list', ['visits' => $a->odpDone(), 'photos' => true])@if ($a->odp_skip_reason)<span class="block text-[10.5px] font-semibold text-telat-amber" title="{{ $a->odp_skip_reason }}">Tidak berkunjung</span>@endif @include('attendance._odp-detail', ['a' => $a])</td>
                                <td class="num">{{ $a->target_closing_hc ?? '-' }}</td>
                                <td class="num">{{ $houses['rumah'] ?: '-' }}</td>
                                <td class="num">{{ $a->aktual_wo ?? '-' }}</td>
                                <td class="num">{{ $a->aktual_hc ?? '-' }}</td>
                                <td class="num">{{ $a->aktual_ditolak ?? '-' }}@if ($houses['prospek'])<span class="block text-[10.5px] whitespace-nowrap text-slate-muted">{{ $houses['prospek'] }} prospek</span>@endif</td>
                                <td class="whitespace-nowrap">
                                    @if ($a->foto_in)@include('attendance._photo', ['type' => 'in'])@endif
                                    @if ($a->foto_out)@include('attendance._photo', ['type' => 'out'])@endif
                                    @unless ($a->foto_in || $a->foto_out)-@endunless
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($a->maps_in)<a href="{{ $a->maps_in }}" target="_blank" rel="noopener" class="font-semibold text-sky-action-deep hover:text-sky-action">Clock-in</a>@endif
                                    @if ($a->maps_out)<span class="text-slate-faint" aria-hidden="true">·</span> <a href="{{ $a->maps_out }}" target="_blank" rel="noopener" class="font-semibold text-sky-action-deep hover:text-sky-action">Clock-out</a>@endif
                                    @unless ($a->maps_in || $a->maps_out)<span class="text-slate-muted">{{ str_starts_with((string) $a->koordinat_in, 'MANUAL') ? 'Input manual' : '-' }}</span>@endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </section>

    @include('attendance._photo-dialog')
</x-layouts.app>
