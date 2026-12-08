{{-- Plan (diisi saat clock-in) dan aktual (diisi saat clock-out). --}}
@php $head = 'px-3 py-1.5 text-[10px] font-bold tracking-[.05em] uppercase'; @endphp
<section class="ui-card overflow-hidden" aria-labelledby="rencanaTitle">
    <div class="ui-card-head">
        <h2 id="rencanaTitle" class="ui-card-title">Plan dan aktual hari ini</h2>
        @if ($record->jam_out)
            <span class="ui-badge ui-badge-hadir">Lengkap</span>
        @endif
    </div>

    <h3 class="{{ $head }} bg-sky-wash text-sky-action-deep">Plan</h3>
    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 p-3 text-[11.5px]">
        <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Stasiun bertugas</dt><dd class="font-semibold text-ink">{{ $record->stasiun_in ?: '-' }}</dd></div>
        <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Rencana wilayah</dt><dd class="font-semibold text-ink">{{ $record->visit_kemana_in ?: '-' }}</dd></div>
        <div class="col-span-2"><dt class="text-slate-muted">Rencana kunjungan ODP</dt><dd>@include('attendance._odp-list', ['visits' => $record->odpPlan(), 'photos' => false])</dd></div>
    </dl>
    <dl class="grid grid-cols-2 divide-x divide-slate-divider border-t border-slate-divider">
        <div class="ui-stat"><dt class="ui-stat-label">Target visit</dt><dd class="ui-stat-value">{{ $record->target_visit ?? '-' }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Target HC</dt><dd class="ui-stat-value">{{ $record->target_closing_hc ?? '-' }}</dd></div>
    </dl>

    <h3 class="{{ $head }} bg-slate-edge text-ink">Aktual</h3>
    @if (! $record->jam_out)
        <p class="ui-card-body text-[11.5px] text-slate-muted">Diisi saat clock-out.</p>
    @else
        <dl class="grid grid-cols-2 gap-x-3 gap-y-2 p-3 text-[11.5px]">
            <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Stasiun dikunjungi</dt><dd class="font-semibold text-ink">{{ $record->stasiun_out ?: '-' }}</dd></div>
            <div class="col-span-2 sm:col-span-1"><dt class="text-slate-muted">Realisasi wilayah</dt><dd class="font-semibold text-ink">{{ $record->visit_kemana_out ?: '-' }}</dd></div>
            <div class="col-span-2"><dt class="text-slate-muted">ODP dikunjungi (ada evidence)</dt><dd>@include('attendance._odp-list', ['visits' => $record->odpDone(), 'photos' => false])@if ($record->odp_skip_reason)<span class="block text-[11px] text-telat-amber">Tidak berkunjung: {{ $record->odp_skip_reason }}</span>@endif</dd></div>
        </dl>
        <dl class="grid grid-cols-3 divide-x divide-slate-divider border-t border-slate-divider">
            <div class="ui-stat"><dt class="ui-stat-label">WO</dt><dd class="ui-stat-value">{{ $record->aktual_wo ?? '-' }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">HC</dt><dd class="ui-stat-value">{{ $record->aktual_hc ?? '-' }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Pending</dt><dd class="ui-stat-value">{{ $record->pending_wo ?? '-' }}</dd></div>
        </dl>
        @if ($record->cid_list)
            <div class="border-t border-slate-divider px-3 py-2.5">
                <p class="ui-label">Customer ID</p>
                <p class="flex flex-wrap gap-1">
                    @foreach (explode(',', $record->cid_list) as $cid)
                        <span class="ui-badge font-mono">{{ trim($cid) }}</span>
                    @endforeach
                </p>
            </div>
        @endif
    @endif
</section>
