{{-- Isi sel ODP di tabel absensi: jumlah lalu kode. $photos: tampilkan foto evidence yang bisa dibuka. --}}
@if ($visits->isEmpty())
    -
@else
    <span class="font-semibold tabular-nums text-ink">{{ $visits->count() }} ODP</span>
    @if ($photos && $visits->contains(fn ($v) => $v->foto))
        <span class="mt-1 flex flex-wrap gap-y-1">
            @foreach ($visits as $v)
                @if ($v->foto)
                    <a href="{{ route('attendance.odp-photo', $v) }}" target="_blank" rel="noopener" class="ui-thumb" title="{{ $v->kode }} · {{ $v->jarak_m }} m dari ODP"
                       data-photo="{{ route('attendance.odp-photo', $v) }}" data-photo-title="Evidence {{ $v->kode }} ({{ $v->jarak_m }} m dari ODP)">
                        <img src="{{ route('attendance.odp-photo', $v) }}" alt="" width="36" height="36" loading="lazy"><span class="mono">{{ $v->kode }}</span>
                    </a>
                @else
                    <span class="mono mr-1 self-end text-[10.5px] text-slate-muted" title="Dicatat Admin tanpa foto">{{ $v->kode }}</span>
                @endif
            @endforeach
        </span>
    @else
        <span class="mono block text-[10.5px] text-slate-muted">{{ $visits->pluck('kode')->implode(', ') }}</span>
    @endif
@endif
