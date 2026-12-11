{{--
    Satu baris prospek di sisi sales, dipakai kotak Pengingat prospek dan halaman Riwayat Prospek.
    Tombol Follow up membuka pop up catatan (clock.partials.followup-dialog).
    Variabel: $house, $today (Y-m-d), $zone, $showFollowUp (true di Riwayat Prospek: tampilkan status follow up).
--}}
@php
    $days = $house->daysUntilReturn($today);
    $showFollowUp = $showFollowUp ?? false;
@endphp
<li class="px-3 py-2">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            <p class="truncate text-[12.5px] font-semibold leading-tight text-ink">{{ $house->nama }}</p>
            <p class="truncate text-[11px] leading-snug text-slate-muted">{{ $house->alamat }}</p>
            <p class="truncate text-[10.5px] leading-snug text-slate-faint"><span class="tabular-nums">{{ $house->no_hp }}</span> · {{ $house->visit->kode }}</p>
        </div>
        <div class="shrink-0 text-right">
            @if ($days === null)
                <span class="ui-badge">Belum dijadwalkan</span>
            @elseif ($days < 0)
                <span class="ui-badge ui-badge-belum">Terlewat {{ abs($days) }} hari</span>
            @elseif ($days === 0)
                <span class="ui-badge ui-badge-telat">Hari ini</span>
            @elseif ($days === 1)
                <span class="ui-badge ui-badge-telat">Besok</span>
            @else
                <span class="ui-badge">{{ $days }} hari lagi</span>
            @endif
            @if ($house->tanggal_kembali)
                <p class="mt-0.5 text-[10px] tabular-nums text-slate-faint">{{ $house->tanggal_kembali->translatedFormat('d M Y') }}</p>
            @endif
        </div>
    </div>
    @if ($house->catatan)
        <p class="mt-0.5 truncate text-[10.5px] text-slate-body">{{ $house->catatan }}</p>
    @endif
    @if ($showFollowUp)
        <p class="mt-1 text-[10.5px] leading-snug">
            @if ($house->followed_up_at)
                <span class="ui-badge ui-badge-hadir">Sudah di-follow up</span>
                <span class="tabular-nums text-slate-muted">{{ $house->followed_up_at->timezone($zone['tz'])->translatedFormat('d M Y, H:i') }}</span>
                <span class="text-slate-body">{{ $house->followup_note ?: 'Tanpa catatan' }}</span>
            @else
                <span class="ui-badge">Belum di-follow up</span>
            @endif
        </p>
    @endif
    <div class="mt-1.5 flex gap-1.5">
        @if ($house->whatsappUrl())
            <a href="{{ $house->whatsappUrl() }}" target="_blank" rel="noopener" class="ui-btn ui-btn-touch flex-1 justify-center">WhatsApp</a>
        @endif
        @if ($house->telUrl())
            <a href="{{ $house->telUrl() }}" class="ui-btn ui-btn-touch flex-1 justify-center">Telepon</a>
        @endif
        <button type="button" class="ui-btn ui-btn-touch flex-1 justify-center {{ $house->followed_up_at ? '' : 'ui-btn-primary' }}" data-dialog-open="fuDialog{{ $house->id }}">{{ $house->followed_up_at ? 'Follow up lagi' : 'Sudah follow up' }}</button>
    </div>
    @include('clock.partials.followup-dialog')
</li>
