{{-- Ringkasan hasil satu absensi dari data rumah di Kunjungan ODP. Dipakai di pop up clock-out dan clock-out susulan. --}}
@php
    $counts = $record->houseCounts();
    $done = $record->odpDone();
@endphp
<section class="rounded-lg border border-slate-edge" aria-labelledby="{{ $summaryId }}">
    <h3 id="{{ $summaryId }}" class="border-b border-slate-divider px-3 py-2 text-[11.5px] font-semibold text-ink">{{ $title }}</h3>
    <dl class="grid grid-cols-4 divide-x divide-slate-divider">
        <div class="ui-stat"><dt class="ui-stat-label">Rumah</dt><dd class="ui-stat-value">{{ $counts['rumah'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">WO</dt><dd class="ui-stat-value">{{ $counts['wo'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">HC</dt><dd class="ui-stat-value">{{ $counts['hc'] }}</dd></div>
        <div class="ui-stat"><dt class="ui-stat-label">Ditolak</dt><dd class="ui-stat-value">{{ $counts['ditolak'] }}</dd><dd class="ui-stat-sub">{{ $counts['prospek'] }} prospek</dd></div>
    </dl>
    <p class="border-t border-slate-divider px-3 py-2 text-[11px] text-slate-muted">
        ODP dikunjungi: <span class="font-semibold tabular-nums text-ink">{{ $done->count() }}</span>@if ($done->isNotEmpty()) <span class="mono">({{ $done->pluck('kode')->implode(', ') }})</span>@endif
        @if ($record->odp_skip_reason)
            <span class="block text-telat-amber">Tidak ada rumah dikunjungi: {{ $record->odp_skip_reason }}</span>
        @endif
    </p>
</section>
