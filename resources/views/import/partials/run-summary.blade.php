@php
    $label = app(\App\Imports\ImportRegistry::class)->find($run->target)?->label() ?? $run->target;
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
@endphp
<p class="text-[11.5px] text-slate-body">
    <span class="font-semibold text-ink">{{ $label }}</span> dari <span class="mono">{{ $run->filename }}</span>,
    {{ $run->created_at->translatedFormat('d M Y H:i') }}{{ $run->user ? ' oleh '.$run->user->name : '' }}
</p>
<dl class="mt-2 grid grid-cols-4 divide-x divide-slate-divider border border-slate-divider rounded-md">
    <div class="ui-stat"><dt class="ui-stat-label">Baru</dt><dd class="ui-stat-value">{{ $fmt($run->created_rows) }}</dd></div>
    <div class="ui-stat"><dt class="ui-stat-label">Diperbarui</dt><dd class="ui-stat-value">{{ $fmt($run->updated_rows) }}</dd></div>
    <div class="ui-stat"><dt class="ui-stat-label">Dilewati</dt><dd class="ui-stat-value">{{ $fmt($run->skipped_rows) }}</dd></div>
    <div class="ui-stat"><dt class="ui-stat-label">Gagal</dt><dd class="ui-stat-value {{ $run->failed_rows ? 'text-belum-red' : '' }}">{{ $fmt($run->failed_rows) }}</dd></div>
</dl>
