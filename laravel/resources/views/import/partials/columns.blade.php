{{-- Kolom yang dikenali satu target impor: yang wajib atau punya aturan khusus di tabel, sisanya cukup didaftar. --}}
@php
    [$detailed, $plain] = collect($target->columns())->partition(fn ($c) => $c->required || $c->note !== '' || $c->aliases);
@endphp
<table class="ui-table">
    <thead><tr><th>Header kolom</th><th>Aturan</th></tr></thead>
    <tbody>
        @foreach ($detailed as $column)
            <tr>
                <td class="whitespace-nowrap">
                    <span class="mono text-ink">{{ $column->name }}</span>
                    @if ($column->required)<span class="ui-badge ui-badge-sky ml-1">Wajib</span>@endif
                </td>
                <td class="text-slate-body">
                    {{ $column->note }}
                    @if ($column->aliases)<span class="text-slate-muted">Juga dibaca dari header {{ implode(', ', $column->aliases) }}.</span>@endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
@if ($plain->isNotEmpty())
    <div class="px-3 py-2.5 border-t border-slate-divider">
        <p class="ui-label !mb-1">Kolom lain yang ikut dibaca ({{ $plain->count() }})</p>
        <p class="mono text-slate-body leading-relaxed">{{ $plain->pluck('name')->implode(', ') }}</p>
    </div>
@endif
