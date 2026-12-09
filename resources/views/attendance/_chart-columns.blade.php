{{--
    Kolom bertumpuk per hari, digambar Chart.js (resources/js/overview-charts.js).
    $days: baris per hari dengan kunci 'date' dan angka per seri. $series: [kunci => [label, token warna]] dari bawah ke atas.
    Angka yang sama ada di tabel di bawah grafik, jadi tooltip hanya pelengkap.
--}}
@php
    $count = count($days);
    $chart = [
        'type' => 'daily',
        'labels' => collect($days)->map(fn ($d) => $count <= 7 ? $d['date']->translatedFormat('D d') : $d['date']->format('d/m'))->all(),
        'titles' => collect($days)->map(fn ($d) => $d['date']->translatedFormat('l, d M Y'))->all(),
        'series' => collect($series)->map(fn ($s, $k) => ['label' => $s[0], 'color' => $s[1], 'data' => collect($days)->pluck($k)->all()])->values()->all(),
    ];
    $summary = collect($series)->map(fn ($s, $k) => $s[0].' '.collect($days)->sum($k))->implode(', ');
@endphp
<div class="px-3 pt-2 pb-3">
    <div class="relative h-52">
        <canvas role="img" aria-label="{{ $title }} per hari, {{ $count }} hari. Total: {{ $summary }}. Rinciannya ada di tabel di bawah grafik." data-chart></canvas>
        <script type="application/json" data-chart-data>@json($chart)</script>
    </div>
</div>
<details class="border-t border-slate-divider">
    <summary class="cursor-pointer px-3 py-1.5 text-[11px] font-semibold text-sky-action-deep hover:text-sky-action">Lihat tabel</summary>
    <div class="max-h-64 overflow-auto border-t border-slate-divider">
        <table class="ui-table ui-table-compact">
            <thead><tr><th>Tanggal</th>@foreach ($series as [$name])<th class="num">{{ $name }}</th>@endforeach<th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($days as $d)
                    <tr>
                        <td class="whitespace-nowrap">{{ $d['date']->translatedFormat('D, d M') }}</td>
                        @foreach (array_keys($series) as $k)<td class="num">{{ $d[$k] }}</td>@endforeach
                        <td class="num font-semibold text-ink">{{ collect(array_keys($series))->sum(fn ($k) => $d[$k]) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
