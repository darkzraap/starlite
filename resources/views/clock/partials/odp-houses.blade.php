{{--
    Rumah di sekitar satu ODP, dalam blok bergaris: angka hasil (Rumah, WO, HC, Ditolak), tombol Tambah Rumah,
    lalu tabel Rumah 1, 2, 3. Baris tabel bisa diketuk untuk diubah selama belum clock-out.
--}}
@php
    $houses = $visit->houses;
    $editable = $canVisit && $visit->hasEvidence();
    $tone = [\App\Models\OdpHouse::WO => 'ui-badge-sky', \App\Models\OdpHouse::HC => 'ui-badge-hadir', \App\Models\OdpHouse::DITOLAK => 'ui-badge-belum'];
    $count = fn (string $hasil) => $houses->where('hasil', $hasil)->count();
    $cols = $editable ? 'grid-cols-[48px_76px_minmax(0,1fr)_40px]' : 'grid-cols-[48px_76px_minmax(0,1fr)]';
@endphp
@if ($visit->hasEvidence() || $houses->isNotEmpty())
    <dl class="grid grid-cols-4 divide-x divide-slate-divider border-b border-slate-divider text-center">
        @foreach (['Rumah' => [$houses->count(), 'text-ink'], 'WO' => [$count(\App\Models\OdpHouse::WO), 'text-sky-action-deep'], 'HC' => [$count(\App\Models\OdpHouse::HC), 'text-hadir-green'], 'Ditolak' => [$count(\App\Models\OdpHouse::DITOLAK), 'text-belum-red']] as $label => [$value, $color])
            <div class="px-1 py-1.5">
                <dt class="ui-stat-label">{{ $label }}</dt>
                <dd class="text-[15px] leading-tight font-bold tabular-nums {{ $value ? $color : 'text-slate-faint' }}">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($editable && $houses->count() < \App\Services\OdpHouseService::MAX_PER_ODP)
        <div class="border-b border-slate-divider p-3">
            <button type="button" class="ui-btn ui-btn-primary h-11! w-full text-[13px]!" data-dialog-open="odpHouseDialog" data-house-open
                    data-house-action="{{ route('clock.house.store', $visit) }}" data-house-title="Rumah {{ $houses->count() + 1 }} · {{ $visit->kode }}"
                    data-house-label="Simpan Rumah {{ $houses->count() + 1 }}">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Rumah {{ $houses->count() + 1 }}
            </button>
        </div>
    @endif

    @if ($houses->isNotEmpty())
        <div class="border-b border-slate-divider">
            <p class="border-b border-slate-divider px-3 py-1.5 text-[11px] text-slate-muted">
                <span class="font-semibold tabular-nums text-ink">{{ $houses->count() }} rumah</span> dicatat{{ $editable ? ' · ketuk baris untuk mengubah' : '' }}
            </p>
            {{-- Kepala tabel rumah --}}
            <div class="grid {{ $cols }} divide-x divide-slate-divider border-b border-slate-divider bg-page-ground text-[10px] font-semibold tracking-[.04em] text-slate-muted uppercase" aria-hidden="true">
                <span class="py-1 text-center">No</span>
                <span class="px-2 py-1">Hasil</span>
                <span class="px-2 py-1">Keterangan</span>
                @if ($editable)<span class="py-1 text-center">Ubah</span>@endif
            </div>
            <ol class="divide-y divide-slate-divider">
                @foreach ($houses as $i => $house)
                    <li>
                        @if ($editable)
                            <button type="button" class="grid {{ $cols }} min-h-11 w-full divide-x divide-slate-divider text-left hover:bg-page-ground" data-dialog-open="odpHouseDialog" data-house-open
                                    data-house-action="{{ route('clock.house.update', $house) }}" data-house-delete="{{ route('clock.house.destroy', $house) }}"
                                    data-house-title="Rumah {{ $i + 1 }} · {{ $visit->kode }}"
                                    data-house-fields="{{ json_encode([...$house->only(['hasil', 'tolak', 'cid', 'alasan', 'nama', 'no_hp', 'alamat', 'catatan']), 'tanggal_kembali' => $house->tanggal_kembali?->toDateString()]) }}">
                        @else
                            <div class="grid {{ $cols }} min-h-9 divide-x divide-slate-divider">
                        @endif
                                <span class="flex items-center justify-center text-[12px] font-bold tabular-nums text-ink"><span class="sr-only">Rumah </span>{{ $i + 1 }}</span>
                                <span class="flex items-center px-2"><span class="ui-badge {{ $tone[$house->hasil] ?? '' }}">{{ $house->hasil }}</span></span>
                                <span class="flex min-w-0 flex-col justify-center px-2 py-1.5 text-[11px] leading-snug">
                                    @if (in_array($house->hasil, \App\Models\OdpHouse::WITH_CID, true))
                                        <span class="text-[10px] font-semibold tracking-[.04em] text-slate-muted uppercase">CID</span>
                                        <span class="mono truncate font-semibold {{ $house->cid ? 'text-ink' : 'text-belum-red' }}">{{ $house->cid ?: 'Belum diisi' }}</span>
                                    @elseif ($house->tolak === \App\Models\OdpHouse::PROSPEK)
                                        {{-- Prospek: tanggal visit kembali di baris pertama supaya tidak terpotong. --}}
                                        <span class="font-semibold text-slate-body">Prospek{{ $house->tanggal_kembali ? ' · kembali '.$house->tanggal_kembali->translatedFormat('d M') : '' }}</span>
                                        <span class="truncate text-slate-muted">{{ collect([$house->nama, $house->no_hp])->filter()->implode(' · ') }}</span>
                                    @elseif ($house->tolak)
                                        <span class="font-semibold text-slate-body">{{ $house->tolak }}</span>
                                        <span class="line-clamp-2 text-slate-muted">{{ $house->alasan }}</span>
                                    @else
                                        <span class="text-slate-faint">-</span>
                                    @endif
                                </span>
                        @if ($editable)
                                <span class="flex items-center justify-center text-slate-muted"><i class="fa-solid fa-pen text-[11px]" aria-hidden="true"></i><span class="sr-only">Ubah</span></span>
                            </button>
                        @else
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
@elseif ($canVisit)
    <p class="border-b border-slate-divider px-3 py-2 text-[11px] text-slate-muted">Rumah di sekitar ODP ini bisa dicatat setelah evidence terkirim.</p>
@endif
