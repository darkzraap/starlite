{{--
    Isi pop up Detail di Attendance Harian (dimuat lewat fetch ke dalam dialog #salesSummary).
    Atas: semua data sales di tanggal itu. Bawah: akumulasi bulan itu dan sejak awal, sampai tanggal itu.
--}}
@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', '.');
    $kmFmt = fn ($n) => number_format((float) $n, 1, ',', '.').' km';
    $tz = \App\Support\Timezone::forProvinsi($a->provinsi);
    $houses = $a->houseCounts();
    $plan = $a->odpPlan();
    $done = $a->odpDone();
    $closed = (bool) $a->jam_out;
    $badge = ['Dikunjungi' => 'ui-badge-hadir', 'Tidak dikunjungi' => 'ui-badge-belum', 'Belum ada evidence' => 'ui-badge-telat', 'Dihapus dari kunjungan' => ''];
    $houseBadge = [\App\Models\OdpHouse::WO => 'ui-badge-sky', \App\Models\OdpHouse::HC => 'ui-badge-hadir', \App\Models\OdpHouse::DITOLAK => 'ui-badge-belum'];
    $percent = fn (int $hc, int $target) => $target > 0 ? round($hc / $target * 100).'%' : null;
    $label = 'text-[10px] font-semibold tracking-[.04em] text-slate-muted uppercase';
@endphp
<div class="ui-sheet-head">
    <div class="min-w-0">
        <h2 id="salesSummaryTitle" class="ui-card-title">{{ $a->nama_sales }}</h2>
        <p class="ui-card-sub">
            <span class="mono">{{ $a->username }}</span>
            @if ($sales->pic) · PIC {{ $sales->pic }} @endif
            · {{ $a->tanggal->translatedFormat('l, d M Y') }}
        </p>
    </div>
    <div class="flex shrink-0 gap-1.5">
        @if ($a->odpVisits->isNotEmpty())
            <a href="{{ route('attendance.odp-map', ['date' => $a->tanggal->toDateString(), 'sales' => $a->username]) }}" class="ui-btn ui-btn-touch">Lihat di peta</a>
        @endif
        <button type="button" class="ui-btn ui-btn-touch" data-summary-close>Tutup</button>
    </div>
</div>

<div class="max-h-[78dvh] overflow-y-auto text-[11.5px]">
    {{-- Hari ini: kehadiran --}}
    <section class="px-3 pt-3" aria-labelledby="summaryToday">
        <h3 id="summaryToday" class="ui-card-title">{{ $date->isSameDay(\Carbon\CarbonImmutable::now($tz['tz'])) ? 'Hari ini' : 'Data '.$date->translatedFormat('d M Y') }}</h3>
        <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2.5 sm:grid-cols-4">
            <div>
                <dt class="{{ $label }}">Clock-in</dt>
                <dd class="mt-0.5 flex flex-wrap items-center gap-1.5">
                    <span class="font-mono font-semibold text-ink">{{ $a->jam_in ? substr($a->jam_in, 0, 5).' '.$tz['label'] : '-' }}</span>
                    @if (! $a->jam_in)
                        <span class="ui-badge ui-badge-belum">Belum clock-in</span>
                    @elseif (strcasecmp((string) $a->status_in, 'Late') === 0)
                        <span class="ui-badge ui-badge-telat">Terlambat</span>
                    @else
                        <span class="ui-badge ui-badge-hadir">Tepat waktu</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="{{ $label }}">Clock-out</dt>
                <dd class="mt-0.5 flex flex-wrap items-center gap-1.5">
                    <span class="font-mono font-semibold text-ink">{{ $a->jam_out ? substr($a->jam_out, 0, 5).' '.$tz['label'] : '-' }}</span>
                    @if ($a->jam_in && ! $a->jam_out)
                        <span class="ui-badge ui-badge-belum">Belum clock-out</span>
                    @elseif ($a->isLateOut())
                        <span class="ui-badge ui-badge-telat">Clock-out susulan</span>
                    @elseif ($a->jam_out)
                        <span class="ui-badge ui-badge-hadir">Lengkap</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="{{ $label }}">Stasiun</dt>
                <dd class="mt-0.5 text-slate-body">
                    {{ $a->stasiun_in ?: $a->stasiun ?: '-' }}
                    @if ($a->stasiun_out && $a->stasiun_out !== $a->stasiun_in)<span class="block text-slate-muted">aktual: {{ $a->stasiun_out }}</span>@endif
                </dd>
            </div>
            <div>
                <dt class="{{ $label }}">Wilayah · jarak GPS</dt>
                <dd class="mt-0.5 text-slate-body">
                    {{ $a->visit_kemana_in ?: '-' }}
                    <span class="block tabular-nums text-slate-muted">{{ $km !== null ? $kmFmt($km).' ditempuh' : 'jarak GPS tidak tercatat' }}</span>
                </dd>
            </div>
        </dl>
        @if ($a->isLateOut() && $a->late_out_reason)
            <div class="ui-note mt-2.5"><p><strong>Alasan clock-out susulan:</strong> {{ $a->late_out_reason }}</p></div>
        @endif
    </section>

    {{-- Hari ini: capaian --}}
    <dl class="mx-3 mt-3 grid grid-cols-4 divide-x divide-y divide-slate-divider overflow-hidden rounded-lg border border-slate-edge sm:grid-cols-8 sm:divide-y-0">
        <div class="ui-stat"><dt class="ui-stat-label">Target visit</dt><dd class="ui-stat-value">{{ $a->target_visit ?? '-' }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">ODP</dt><dd class="ui-stat-value">{{ $done->count() }}</dd><dd class="ui-stat-sub">dari plan {{ $plan->count() }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Rumah</dt><dd class="ui-stat-value">{{ $houses['rumah'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">WO</dt><dd class="ui-stat-value">{{ $a->aktual_wo ?? $houses['wo'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">HC</dt><dd class="ui-stat-value text-hadir-green">{{ $a->aktual_hc ?? $houses['hc'] }}</dd><dd class="ui-stat-sub">target {{ $a->target_closing_hc ?? '-' }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Ditolak</dt><dd class="ui-stat-value {{ $houses['ditolak'] ? 'text-belum-red' : '' }}">{{ $a->aktual_ditolak ?? $houses['ditolak'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Prospek</dt><dd class="ui-stat-value">{{ $houses['prospek'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Tdk berminat</dt><dd class="ui-stat-value">{{ $houses['tidak_berminat'] }}</dd></div>
    </dl>

    {{-- Hari ini: ODP --}}
    <section class="px-3 pt-3" aria-labelledby="summaryOdp">
        <h3 id="summaryOdp" class="{{ $label }}">Kunjungan ODP</h3>
        @if ($a->odp_skip_reason)
            <p class="mt-1"><span class="font-semibold text-telat-amber">Tidak berkunjung:</span> {{ $a->odp_skip_reason }}</p>
        @endif
        @if ($a->odpVisits->isEmpty())
            <p class="mt-1 text-slate-muted">Tidak ada ODP yang direncanakan.</p>
        @else
            <ul class="mt-1 divide-y divide-slate-divider rounded-lg border border-slate-edge">
                @foreach ($a->odpVisits as $v)
                    @php $status = $v->statusLabel($closed); @endphp
                    <li class="flex flex-wrap items-center gap-x-2 gap-y-1 px-2.5 py-1.5">
                        <span class="mono font-semibold text-ink">{{ $v->kode }}</span>
                        <span class="ui-badge {{ $v->planned ? 'ui-badge-sky' : '' }}">{{ $v->planned ? 'Plan' : 'Tambahan' }}</span>
                        <span class="ui-badge {{ $badge[$status] }}">{{ $status }}</span>
                        <span class="ml-auto tabular-nums text-slate-muted">
                            @if ($v->houses->isNotEmpty())
                                {{ $v->houses->count() }} rumah · WO {{ $v->houses->where('hasil', \App\Models\OdpHouse::WO)->count() }} · HC {{ $v->houses->where('hasil', \App\Models\OdpHouse::HC)->count() }} · Ditolak {{ $v->houses->where('hasil', \App\Models\OdpHouse::DITOLAK)->count() }}
                            @elseif ($v->hasEvidence() && ! $v->manual)
                                evidence {{ $v->evidence_at->timezone($tz['tz'])->format('H:i') }} {{ $tz['label'] }} · belum ada rumah
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Hari ini: WO dan HC beserta CID --}}
    <section class="px-3 pt-3" aria-labelledby="summaryClosings">
        <h3 id="summaryClosings" class="{{ $label }}">WO &amp; HC <span class="tabular-nums">({{ $closings->count() }})</span></h3>
        @if ($closings->isEmpty())
            <p class="mt-1 text-slate-muted">{{ $a->cid_list ? 'CID tercatat: '.$a->cid_list : 'Tidak ada rumah yang dicatat sebagai WO atau HC.' }}</p>
        @else
            <div class="mt-1 overflow-x-auto rounded-lg border border-slate-edge">
                <table class="w-full text-left">
                    <thead>
                        <tr class="border-b border-slate-divider bg-page-ground {{ $label }}">
                            <th class="px-2.5 py-1.5">Hasil</th><th class="px-2.5 py-1.5">CID</th><th class="px-2.5 py-1.5">ODP</th><th class="px-2.5 py-1.5 text-right">Rumah</th><th class="px-2.5 py-1.5"><span class="sr-only">Lokasi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-divider">
                        @foreach ($closings as ['house' => $h, 'kode' => $kode, 'no' => $no])
                            <tr>
                                <td class="px-2.5 py-1.5"><span class="ui-badge {{ $houseBadge[$h->hasil] }}">{{ $h->hasil }}</span></td>
                                <td class="mono px-2.5 py-1.5 font-semibold whitespace-nowrap {{ $h->cid ? 'text-ink' : 'text-belum-red' }}">{{ $h->cid ?: 'belum diisi' }}</td>
                                <td class="mono px-2.5 py-1.5 whitespace-nowrap text-slate-body">{{ $kode }}</td>
                                <td class="px-2.5 py-1.5 text-right tabular-nums">{{ $no }}</td>
                                <td class="px-2.5 py-1.5 text-right">
                                    @if ($h->lat !== null)<a href="https://www.google.com/maps?q={{ $h->lat }},{{ $h->lng }}" target="_blank" rel="noopener" class="ui-btn h-6! px-2! text-[10.5px]!">Maps</a>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- Hari ini: prospek --}}
    <section class="px-3 pt-3" aria-labelledby="summaryProspects">
        <h3 id="summaryProspects" class="{{ $label }}">Prospek <span class="tabular-nums">({{ $prospects->count() }})</span></h3>
        @if ($prospects->isEmpty())
            <p class="mt-1 text-slate-muted">Tidak ada rumah yang dicatat sebagai prospek.</p>
        @else
            <ul class="mt-1 divide-y divide-slate-divider rounded-lg border border-slate-edge">
                @foreach ($prospects as ['house' => $h, 'kode' => $kode, 'no' => $no])
                    @php $wa = $h->whatsappUrl(); @endphp
                    <li class="flex flex-wrap items-start gap-x-3 gap-y-1.5 px-2.5 py-2">
                        <div class="min-w-0 flex-1 basis-56">
                            <p class="flex flex-wrap items-baseline gap-x-2 font-semibold text-ink">{{ $h->nama ?: '-' }}<span class="mono font-semibold text-slate-body">{{ $h->no_hp }}</span></p>
                            @if ($h->alamat)<p class="text-slate-body">{{ $h->alamat }}</p>@endif
                            @if ($h->tanggal_kembali)<p class="font-semibold text-slate-body">Visit kembali: <span class="tabular-nums">{{ $h->tanggal_kembali->translatedFormat('D, d M Y') }}</span></p>@endif
                            @if ($h->catatan)<p class="text-slate-muted">Catatan: {{ $h->catatan }}</p>@endif
                            <p class="text-[10.5px] text-slate-muted"><span class="mono">{{ $kode }}</span> · Rumah {{ $no }}{{ $h->jarak_m !== null ? ' · '.$fmt($h->jarak_m).' m dari ODP' : '' }}</p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            @if ($h->no_hp)
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $h->no_hp) }}" class="ui-btn h-6! px-2! text-[10.5px]!">Telepon</a>
                                @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="ui-btn h-6! px-2! text-[10.5px]!">WhatsApp</a>@endif
                            @endif
                            @if ($h->lat !== null)
                                <a href="https://www.google.com/maps?q={{ $h->lat }},{{ $h->lng }}" target="_blank" rel="noopener" class="ui-btn h-6! px-2! text-[10.5px]!">Maps</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Hari ini: tidak berminat --}}
    @if ($refusals->isNotEmpty())
        <section class="px-3 pt-3" aria-labelledby="summaryRefusals">
            <h3 id="summaryRefusals" class="{{ $label }}">Tidak berminat <span class="tabular-nums">({{ $refusals->count() }})</span></h3>
            <ul class="mt-1 divide-y divide-slate-divider rounded-lg border border-slate-edge">
                @foreach ($refusals as ['house' => $h, 'kode' => $kode, 'no' => $no])
                    <li class="flex gap-2 px-2.5 py-1.5">
                        <span class="shrink-0 text-slate-muted"><span class="mono">{{ $kode }}</span> · Rumah {{ $no }}</span>
                        <span class="min-w-0 text-slate-body">{{ $h->alasan }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Akumulasi --}}
    <section class="mt-3 border-t border-slate-divider px-3 py-3" aria-labelledby="summaryTotals">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 id="summaryTotals" class="ui-card-title">Ringkasan sales</h3>
            <a href="{{ route('rekap.index', ['q' => $a->username, 'semua' => 1]) }}" class="font-semibold text-sky-action-deep hover:text-sky-action">Buka Rekap Akumulasi</a>
        </div>
        <div class="mt-2 overflow-x-auto rounded-lg border border-slate-edge">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-slate-divider bg-page-ground {{ $label }}">
                        <th class="px-2.5 py-1.5"></th>
                        <th class="px-2.5 py-1.5 text-right">{{ $date->translatedFormat('F Y') }}<span class="block font-medium tracking-normal normal-case">1 s/d {{ $date->translatedFormat('d M') }}</span></th>
                        <th class="px-2.5 py-1.5 text-right">Sejak awal<span class="block font-medium tracking-normal normal-case">s/d {{ $date->translatedFormat('d M Y') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-divider tabular-nums">
                    @foreach ([
                        ['Hari hadir', $fmt($month['hadir']), $fmt($all['hadir'])],
                        ['Tepat waktu', $fmt($month['tepat']), $fmt($all['tepat'])],
                        ['Terlambat', $fmt($month['telat']), $fmt($all['telat'])],
                        ['Clock-out susulan', $fmt($month['susulan']), $fmt($all['susulan'])],
                        ['Izin disetujui', $fmt($month['izin']), $fmt($all['izin'])],
                        ['Belum clock-in', $fmt($month['belum_in']).' hari', '-'],
                        ['HC dari target', $fmt($month['hc']).' / '.$fmt($month['target_hc']).($percent($month['hc'], $month['target_hc']) ? ' · '.$percent($month['hc'], $month['target_hc']) : ''), $fmt($all['hc']).' / '.$fmt($all['target_hc']).($percent($all['hc'], $all['target_hc']) ? ' · '.$percent($all['hc'], $all['target_hc']) : '')],
                        ['WO', $fmt($month['wo']), $fmt($all['wo'])],
                        ['Ditolak', $fmt($month['ditolak']), $fmt($all['ditolak'])],
                        ['Prospek', $fmt($month['prospek']), $fmt($all['prospek'])],
                        ['Rumah dikunjungi', $fmt($month['rumah']), $fmt($all['rumah'])],
                        ['ODP dikunjungi / plan', $fmt($month['odp_aktual']).' / '.$fmt($month['odp_plan']), $fmt($all['odp_aktual']).' / '.$fmt($all['odp_plan'])],
                        ['Jarak GPS', $kmFmt($month['km']), $kmFmt($all['km'])],
                    ] as [$name, $monthValue, $allValue])
                        <tr>
                            <th scope="row" class="px-2.5 py-1 font-medium text-slate-body">{{ $name }}</th>
                            <td class="px-2.5 py-1 text-right font-semibold text-ink">{{ $monthValue }}</td>
                            <td class="px-2.5 py-1 text-right font-semibold text-ink">{{ $allValue }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
