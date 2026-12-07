<?php

namespace App\Http\Controllers;

use App\Services\PicStatsService;
use App\Support\ColumnFilter;
use App\Support\GajiCalculator;
use App\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Statistik kehadiran per PIC (khusus Admin karena memuat gaji). */
class PicStatsController extends Controller
{
    public function __construct(private PicStatsService $stats) {}

    public function index(Request $request): View
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        try {
            $date = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('date'), 'Asia/Jakarta') : $today;
        } catch (\Throwable) {
            $date = $today;
        }
        $date = ($date ?: $today)->min($today);

        $pics = $this->stats->forDate($date);
        $rows = ColumnFilter::collection($pics, [
            'pic' => fn (array $p) => $p['pic'],
            'sales' => fn (array $p) => $p['total'],
            'hadir' => fn (array $p) => $p['hadir'],
            'izin' => fn (array $p) => $p['izin'],
            'belum' => fn (array $p) => $p['belum'],
            'tepat' => fn (array $p) => $p['tepat'],
            'telat' => fn (array $p) => $p['telat'],
            'pulang' => fn (array $p) => $p['pulang'],
            'hc_hari' => fn (array $p) => $p['hc_hari'],
            'hc_bulan' => fn (array $p) => $p['hc_bulan'],
            'hadir_pct' => fn (array $p) => $p['rate'].'%',
            'gaji' => fn (array $p) => GajiCalculator::rupiah($p['gaji']),
        ]);

        return view('pic-stats.index', [
            'date' => $date,
            'pics' => Pagination::of($rows),
            'allPics' => $pics,
            'filteredPics' => $rows,
            'monthLabel' => GajiCalculator::MONTHS[$date->month - 1].' '.$date->year,
        ]);
    }
}
