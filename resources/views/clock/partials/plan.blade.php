{{-- Rencana hari ini (setelah clock-in) dan capaian (setelah clock-out). --}}
<section class="ui-card" aria-labelledby="rencanaTitle">
    <div class="ui-card-head">
        <h2 id="rencanaTitle" class="ui-card-title">{{ $record->jam_out ? 'Rencana dan capaian hari ini' : 'Rencana hari ini' }}</h2>
        @if ($record->jam_out)
            <span class="ui-badge ui-badge-hadir">Lengkap</span>
        @endif
    </div>
    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 p-3 text-[11.5px]">
        <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Stasiun bertugas</dt><dd class="font-semibold text-ink">{{ $record->stasiun_in ?: '-' }}</dd></div>
        <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Rencana wilayah</dt><dd class="font-semibold text-ink">{{ $record->visit_kemana_in ?: '-' }}</dd></div>
        @if ($record->jam_out)
            <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Stasiun dikunjungi</dt><dd class="font-semibold text-ink">{{ $record->stasiun_out ?: '-' }}</dd></div>
            <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Realisasi wilayah</dt><dd class="font-semibold text-ink">{{ $record->visit_kemana_out ?: '-' }}</dd></div>
        @endif
    </dl>
    <dl class="grid grid-cols-3 divide-x divide-slate-divider border-t border-slate-divider sm:grid-cols-5">
        <div class="ui-stat"><dt class="ui-stat-label">Target visit</dt><dd class="ui-stat-value">{{ $record->target_visit ?? '-' }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Target HC</dt><dd class="ui-stat-value">{{ $record->target_closing_hc ?? '-' }}</dd></div>
        @if ($record->jam_out)
            <div class="ui-stat"><dt class="ui-stat-label">WO</dt><dd class="ui-stat-value">{{ $record->aktual_wo ?? '-' }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">HC</dt><dd class="ui-stat-value">{{ $record->aktual_hc ?? '-' }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Pending</dt><dd class="ui-stat-value">{{ $record->pending_wo ?? '-' }}</dd></div>
        @endif
    </dl>
    @if ($record->jam_out && $record->cid_list)
        <div class="border-t border-slate-divider px-3 py-2.5">
            <p class="ui-label">Customer ID</p>
            <p class="flex flex-wrap gap-1">
                @foreach (explode(',', $record->cid_list) as $cid)
                    <span class="ui-badge font-mono">{{ trim($cid) }}</span>
                @endforeach
            </p>
        </div>
    @endif
</section>
