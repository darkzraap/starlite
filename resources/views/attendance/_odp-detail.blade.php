{{--
    Tombol kecil Detail ODP dan pop up-nya untuk satu absensi.
    Semua isinya dari riwayat absensi (kode, stasiun, dan titik ODP disalin saat dipilih),
    jadi tetap lengkap walau data ODP Track sudah dihapus.
--}}
@if ($a->odpVisits->isNotEmpty() || $a->odp_skip_reason)
    @php
        $closed = (bool) $a->jam_out;
        $tz = \App\Support\Timezone::forProvinsi($a->provinsi);
        $maps = fn ($lat, $lng) => "https://www.google.com/maps?q={$lat},{$lng}";
        $badge = ['Dikunjungi' => 'ui-badge-hadir', 'Tidak dikunjungi' => 'ui-badge-belum', 'Belum ada evidence' => 'ui-badge-telat', 'Dihapus dari kunjungan' => ''];
        $dialogId = 'odpDetail'.$a->id;
        $portBadge = ['Terisi' => 'ui-badge-sky', 'Kosong' => '', 'Isolir' => 'ui-badge-telat', 'Dismantle' => 'ui-badge-belum'];
        $houseBadge = [\App\Models\OdpHouse::WO => 'ui-badge-sky', \App\Models\OdpHouse::HC => 'ui-badge-hadir', \App\Models\OdpHouse::DITOLAK => 'ui-badge-belum'];
        $houseTotal = $a->odpHouses()->count();
    @endphp
    <button type="button" class="ui-btn mt-1 h-6! px-2! text-[10.5px]!" data-dialog-open="{{ $dialogId }}">Detail ODP</button>

    <dialog id="{{ $dialogId }}" class="ui-dialog w-[min(640px,calc(100vw-24px))]! text-left whitespace-normal" aria-labelledby="{{ $dialogId }}Title">
        <div class="ui-sheet-head">
            <div class="min-w-0">
                <h2 id="{{ $dialogId }}Title" class="ui-card-title">Detail ODP · {{ $a->nama_sales }}</h2>
                <p class="ui-card-sub">
                    {{ $a->tanggal->translatedFormat('l, d M Y') }} ·
                    plan <span class="tabular-nums">{{ $a->odpPlan()->count() }}</span> ·
                    dikunjungi <span class="tabular-nums">{{ $a->odpDone()->count() }}</span>
                    @if ($houseTotal) · <span class="tabular-nums">{{ $houseTotal }}</span> rumah @endif
                </p>
            </div>
            <div class="flex shrink-0 gap-1.5">
                @if ($a->odpVisits->isNotEmpty() && auth()->user()->can('dashboard.view'))
                    <a href="{{ route('attendance.odp-map', ['date' => $a->tanggal->toDateString(), 'sales' => $a->username]) }}" class="ui-btn ui-btn-touch">Lihat di peta</a>
                @endif
                <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
            </div>
        </div>

        @if ($a->odp_skip_reason)
            <div class="border-b border-slate-divider px-3 py-2.5 text-[11.5px]">
                <p class="font-semibold text-telat-amber">Tidak ada rumah dikunjungi{{ $a->odp_skip_at ? ' · dicatat '.$a->odp_skip_at->timezone($tz['tz'])->format('H:i').' '.$tz['label'] : '' }}</p>
                <p class="text-slate-body">{{ $a->odp_skip_reason }}</p>
            </div>
        @endif

        @if ($a->odpVisits->isEmpty())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Tidak ada ODP yang direncanakan.</p>
        @else
            <ul class="max-h-[65dvh] divide-y divide-slate-divider overflow-y-auto">
                @foreach ($a->odpVisits as $v)
                    @php $status = $v->statusLabel($closed); @endphp
                    <li class="flex gap-3 px-3 py-2.5 text-[11.5px]">
                        <div class="min-w-0 flex-1 space-y-1">
                            <p class="flex flex-wrap items-center gap-1.5">
                                <span class="mono text-[12px] font-bold text-ink">{{ $v->kode }}</span>
                                <span class="ui-badge {{ $v->planned ? 'ui-badge-sky' : '' }}">{{ $v->planned ? 'Plan' : 'Tambahan' }}</span>
                                <span class="ui-badge {{ $badge[$status] }}">{{ $status }}</span>
                                @if ($v->hasEvidence() && $v->manual)<span class="ui-badge">Dicatat Admin</span>@endif
                            </p>
                            <p class="text-slate-muted">
                                {{ $v->stasiun ?: 'Stasiun tidak tercatat' }}
                                @if ($v->hasEvidence() && ! $v->manual)
                                    · evidence {{ $v->evidence_at->timezone($tz['tz'])->format('H:i') }} {{ $tz['label'] }}
                                    · <span class="tabular-nums">{{ number_format($v->jarak_m, 0, ',', '.') }} m</span> dari ODP
                                @endif
                            </p>
                            <dl class="grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5">
                                <dt class="text-slate-muted">Lokasi ODP</dt>
                                <dd>
                                    @if ($v->odp_lat !== null)
                                        <a href="{{ $maps($v->odp_lat, $v->odp_lng) }}" target="_blank" rel="noopener" class="mono font-semibold text-sky-action-deep hover:text-sky-action">{{ $v->odp_lat }}, {{ $v->odp_lng }}</a>
                                    @else
                                        <span class="text-slate-faint">tidak tercatat</span>
                                    @endif
                                </dd>
                                @if ($v->lat !== null)
                                    <dt class="text-slate-muted">Lokasi evidence</dt>
                                    <dd><a href="{{ $maps($v->lat, $v->lng) }}" target="_blank" rel="noopener" class="mono font-semibold text-sky-action-deep hover:text-sky-action">{{ $v->lat }}, {{ $v->lng }}</a></dd>
                                @endif
                            </dl>
                            @if ($v->ports)
                                <div class="pt-1">
                                    <p class="text-slate-muted">
                                        Status port saat evidence:
                                        @foreach ($v->portCounts() as $portStatus => $total)
                                            <span class="font-semibold text-slate-body">{{ $portStatus }} <span class="tabular-nums">{{ $total }}</span></span>@if (! $loop->last) · @endif
                                        @endforeach
                                    </p>
                                    <div class="mt-1 overflow-x-auto rounded-md border border-slate-edge">
                                        <table class="w-full text-left text-[11px]">
                                            <thead>
                                                <tr class="border-b border-slate-divider bg-page-ground text-[10px] font-semibold tracking-[.04em] text-slate-muted uppercase">
                                                    <th class="px-2 py-1 text-right">Port</th><th class="px-2 py-1">Status</th><th class="px-2 py-1">ID Pelanggan</th><th class="px-2 py-1">SN ONT</th><th class="px-2 py-1">Remark</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-divider">
                                                @foreach ($v->ports as $port)
                                                    <tr>
                                                        <td class="px-2 py-1 text-right tabular-nums">{{ $port['port'] }}</td>
                                                        <td class="px-2 py-1"><span class="ui-badge {{ $portBadge[$port['status']] ?? '' }}">{{ $port['status'] }}</span></td>
                                                        <td class="mono px-2 py-1 whitespace-nowrap">{{ $port['id_pelanggan'] ?: '-' }}</td>
                                                        <td class="mono max-w-56 px-2 py-1 break-all">{{ $port['sn_ont'] ?: '-' }}</td>
                                                        <td class="px-2 py-1 text-slate-muted">{{ $port['remark'] ?: '-' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @elseif ($v->hasEvidence())
                                <p class="text-slate-faint">Status port tidak tercatat untuk evidence ini.</p>
                            @endif
                            @if ($v->houses->isNotEmpty())
                                <div class="pt-1">
                                    <p class="text-slate-muted">
                                        Rumah dikunjungi <span class="font-semibold tabular-nums text-slate-body">{{ $v->houses->count() }}</span>
                                        · WO <span class="font-semibold tabular-nums text-slate-body">{{ $v->houses->where('hasil', \App\Models\OdpHouse::WO)->count() }}</span>
                                        · HC <span class="font-semibold tabular-nums text-slate-body">{{ $v->houses->where('hasil', \App\Models\OdpHouse::HC)->count() }}</span>
                                        · Ditolak <span class="font-semibold tabular-nums text-slate-body">{{ $v->houses->where('hasil', \App\Models\OdpHouse::DITOLAK)->count() }}</span>
                                    </p>
                                    <div class="mt-1 overflow-x-auto rounded-md border border-slate-edge">
                                        <table class="w-full text-left text-[11px]">
                                            <thead>
                                                <tr class="border-b border-slate-divider bg-page-ground text-[10px] font-semibold tracking-[.04em] text-slate-muted uppercase">
                                                    <th class="px-2 py-1 text-right">Rumah</th><th class="px-2 py-1">Hasil</th><th class="px-2 py-1">Keterangan</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-divider">
                                                @foreach ($v->houses as $house)
                                                    <tr class="align-top">
                                                        <td class="px-2 py-1 text-right tabular-nums">{{ $loop->iteration }}</td>
                                                        <td class="px-2 py-1 whitespace-nowrap">
                                                            <span class="ui-badge {{ $houseBadge[$house->hasil] ?? '' }}">{{ $house->hasil }}</span>
                                                            @if ($house->tolak)<span class="block pt-0.5 text-slate-muted">{{ $house->tolak }}</span>@endif
                                                        </td>
                                                        <td class="px-2 py-1">
                                                            @if (in_array($house->hasil, \App\Models\OdpHouse::WITH_CID, true))
                                                                <span class="text-slate-muted">CID</span> <span class="mono font-semibold {{ $house->cid ? 'text-ink' : 'text-belum-red' }}">{{ $house->cid ?: 'belum diisi' }}</span>
                                                            @elseif ($house->tolak === \App\Models\OdpHouse::PROSPEK)
                                                                <span class="font-semibold text-ink">{{ $house->nama }}</span>
                                                                · <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $house->no_hp) }}" class="mono font-semibold text-sky-action-deep hover:text-sky-action">{{ $house->no_hp }}</a>
                                                                <span class="block text-slate-body">{{ $house->alamat }}</span>
                                                                @if ($house->tanggal_kembali)<span class="block font-semibold text-slate-body">Visit kembali: {{ $house->tanggal_kembali->translatedFormat('D, d M Y') }}</span>@endif
                                                                @if ($house->catatan)<span class="block text-slate-muted">Catatan: {{ $house->catatan }}</span>@endif
                                                            @elseif ($house->tolak === \App\Models\OdpHouse::TIDAK_BERMINAT)
                                                                <span class="text-slate-body">{{ $house->alasan }}</span>
                                                            @else
                                                                <span class="text-slate-muted">-</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        </div>
                        @if ($v->foto)
                            <a href="{{ route('attendance.odp-photo', $v) }}" target="_blank" rel="noopener" class="ui-thumb shrink-0" data-photo="{{ route('attendance.odp-photo', $v) }}" data-photo-title="Evidence {{ $v->kode }}">
                                <img src="{{ route('attendance.odp-photo', $v) }}" alt="" width="36" height="36" loading="lazy"><span>Foto</span>
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </dialog>
@endif
