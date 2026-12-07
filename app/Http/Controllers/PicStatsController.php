<?php

namespace App\Http\Controllers;

use App\Services\PicStatsService;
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

        return view('pic-stats.index', [
            'date' => $date,
            'pics' => Pagination::of($pics),
            'allPics' => $pics,
            'monthLabel' => GajiCalculator::MONTHS[$date->month - 1].' '.$date->year,
        ]);
    }
}
