<x-layouts.app title="Riwayat Prospek" breadcrumb="Prospek rumah">
    <section class="ui-card" aria-labelledby="historyTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <div class="min-w-0">
                <h2 id="historyTitle" class="ui-card-title">Riwayat prospek</h2>
                <p class="ui-card-sub">Semua prospek yang kamu catat. Kirim follow up kapan saja.</p>
            </div>
            <div class="flex w-full items-center gap-1.5">
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input min-w-0 flex-1" placeholder="Nama, no HP, alamat">
                @if ($followUp !== 'semua')<input type="hidden" name="fu" value="{{ $followUp }}">@endif
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Cari</button>
                @if ($search !== '')<a href="{{ route('sales.prospects', array_filter(['fu' => $followUp === 'semua' ? null : $followUp])) }}" class="ui-btn ui-btn-touch">Reset</a>@endif
            </div>
        </form>
        <nav class="flex max-w-full gap-1.5 overflow-x-auto border-b border-slate-divider px-3 py-2" aria-label="Status follow up">
            @foreach (\App\Http\Controllers\ProspectController::FOLLOW_UPS as $key => $pill)
                <a href="{{ route('sales.prospects', array_filter([...request()->except(['page', 'fu']), 'fu' => $key === 'semua' ? null : $key])) }}"
                   class="ui-pill {{ $followUp === $key ? 'ui-pill-active' : '' }}" @if ($followUp === $key) aria-current="true" @endif>
                    {{ $pill }} <span class="ui-pill-count">{{ number_format($counts[$key], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </nav>

        @if ($rows->isEmpty())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $search !== '' || $followUp !== 'semua' ? 'Tidak ada prospek yang cocok.' : 'Belum ada prospek. Rumah yang dicatat sebagai Ditolak · Prospek muncul di sini.' }}</p>
        @else
            <ul class="divide-y divide-slate-divider">
                @foreach ($rows as $house)
                    @include('clock.partials.prospect-row', ['showFollowUp' => true])
                @endforeach
            </ul>
            {{ $rows->links() }}
        @endif
    </section>
</x-layouts.app>
