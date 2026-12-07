@if ($paginator->hasPages())
    @php $fmt = fn ($n) => number_format($n, 0, ',', '.'); @endphp
    <nav class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-divider px-3 py-2" aria-label="Halaman tabel" data-pagination>
        <p class="text-[10.5px] tabular-nums text-slate-muted">{{ $fmt($paginator->firstItem()) }} sampai {{ $fmt($paginator->lastItem()) }} dari {{ $fmt($paginator->total()) }}</p>
        <div class="flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="ui-btn ui-btn-touch opacity-50" aria-disabled="true">Sebelumnya</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="ui-btn ui-btn-touch">Sebelumnya</a>
            @endif

            <span class="px-1 text-[11px] tabular-nums text-slate-muted sm:hidden">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-1 text-slate-muted max-sm:hidden">{{ $element }}</span>
                @else
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="ui-btn ui-btn-dark tabular-nums max-sm:hidden!" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="ui-btn tabular-nums max-sm:hidden!" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="ui-btn ui-btn-touch">Berikutnya</a>
            @else
                <span class="ui-btn ui-btn-touch opacity-50" aria-disabled="true">Berikutnya</span>
            @endif
        </div>
    </nav>
@endif
