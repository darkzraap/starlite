<?php

namespace App\Http\Controllers;

use App\Services\RekapService;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\SalesScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Akumulasi kehadiran dan capaian per sales untuk satu periode. */
class RekapController extends Controller
{
    public function __construct(private RekapService $rekap) {}

    public function index(Request $request): View
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $all = $request->boolean('semua');

        // Bawaan: bulan berjalan sampai hari ini.
        $from = $all ? null : $this->date($request->query('dari')) ?? $today->startOfMonth()->toDateString();
        $to = $all ? null : $this->date($request->query('sampai')) ?? $today->toDateString();
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $search = trim((string) $request->query('q'));
        $status = in_array($request->query('status'), ['Inhouse', 'Freelance'], true) ? $request->query('status') : null;

        $sales = SalesScope::for($request->user())
            ->when($status, fn ($c) => $c->where('status', $status))
            ->when($search !== '', fn ($c) => $c->filter(fn ($s) => str_contains(
                mb_strtolower($s->name.' '.$s->username.' '.$s->stasiun.' '.$s->provinsi.' '.$s->pic),
                mb_strtolower($search),
            )))->values();

        $result = $this->rekap->summarize($sales, $from, $to);
        $rows = $result['rows'];

        return view('rekap.index', [
            'from' => $from, 'to' => $to, 'all' => $all, 'search' => $search, 'status' => $status,
            // Filter kolom hanya menyaring tabel; kartu total tetap mengikuti periode dan pencarian.
            'rows' => Pagination::of(ColumnFilter::collection($rows, [
                'sales' => fn (array $r) => $r['user']->name.' '.$r['user']->username,
                'kontrak' => fn (array $r) => $r['user']->status ?: '-',
                'stasiun' => fn (array $r) => $r['user']->stasiun.' '.$r['user']->provinsi,
                'izin' => fn (array $r) => $r['izin'],
                'km' => fn (array $r) => number_format($r['km'], 2, ',', '.'),
                'belum_in' => fn (array $r) => $r['belum_in'],
                'hadir' => fn (array $r) => $r['hadir'],
                'tepat' => fn (array $r) => $r['tepat'],
                'telat' => fn (array $r) => $r['telat'],
                'belum_out' => fn (array $r) => $r['belum_out'],
                'lengkap' => fn (array $r) => $r['lengkap'],
                'visit' => fn (array $r) => $r['target_visit'],
                'odp_plan' => fn (array $r) => $r['odp_plan'],
                'odp_aktual' => fn (array $r) => $r['odp_aktual'],
                'wo' => fn (array $r) => $r['wo'],
                'target_hc' => fn (array $r) => $r['target_hc'],
                'hc' => fn (array $r) => $r['hc'],
            ])),
            'days' => $result['days'],
            'totals' => [
                'hadir' => $rows->sum('hadir'), 'telat' => $rows->sum('telat'), 'izin' => $rows->sum('izin'),
                'belum_in' => $rows->sum('belum_in'), 'hc' => $rows->sum('hc'), 'target_hc' => $rows->sum('target_hc'),
                'wo' => $rows->sum('wo'), 'km' => $rows->sum('km'),
            ],
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
