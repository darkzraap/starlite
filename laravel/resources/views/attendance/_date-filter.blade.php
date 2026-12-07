{{-- Pilih tanggal + navigasi hari sebelumnya/berikutnya. Parameter lain di URL dipertahankan. --}}
@php
    $route = request()->route()->getName();
    $keep = request()->except(['date', 'page']);
    $isToday = $date->isSameDay(now('Asia/Jakarta'));
@endphp
<form method="GET" class="flex items-center gap-1.5" aria-label="Pilih tanggal">
    @foreach ($keep as $key => $value)
        @if (is_string($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <a href="{{ route($route, [...$keep, 'date' => $date->subDay()->toDateString()]) }}" class="ui-btn ui-btn-touch px-2!" aria-label="Hari sebelumnya"><i class="fa-solid fa-chevron-left text-[10px]" aria-hidden="true"></i></a>
    <label for="date" class="sr-only">Tanggal</label>
    <input id="date" name="date" type="date" value="{{ $date->toDateString() }}" max="{{ now('Asia/Jakarta')->toDateString() }}" class="ui-input w-auto! tabular-nums" onchange="this.form.requestSubmit()">
    <a href="{{ route($route, [...$keep, 'date' => $date->addDay()->toDateString()]) }}" class="ui-btn ui-btn-touch px-2! {{ $isToday ? 'pointer-events-none opacity-50' : '' }}" aria-label="Hari berikutnya" @if ($isToday) aria-disabled="true" tabindex="-1" @endif><i class="fa-solid fa-chevron-right text-[10px]" aria-hidden="true"></i></a>
    @unless ($isToday)
        <a href="{{ route($route, $keep) }}" class="ui-btn ui-btn-touch">Hari ini</a>
    @endunless
    <noscript><button type="submit" class="ui-btn">Tampilkan</button></noscript>
</form>
