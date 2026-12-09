<?php

namespace App\Http\Controllers;

use App\Services\RekapService;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\SalesScope;
use App\Support\SheetExport;
use App\Support\XlsxWriter as X;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Akumulasi kehadiran dan capaian per sales untuk satu periode. */
class RekapController extends Controller
{
    public function __construct(private RekapService $rekap) {}

    public function index(Request $request): View
    {
        $data = $this->load($request);
        $rows = $data['all'];

        return view('rekap.index', [
            'from' => $data['from'], 'to' => $data['to'], 'all' => $data['allDates'], 'search' => $data['search'], 'status' => $data['status'],
            // Filter kolom hanya menyaring tabel; kartu total tetap mengikuti periode dan pencarian.
            'rows' => Pagination::of($data['rows']),
            'days' => $data['days'],
            'totals' => [
                'hadir' => $rows->sum('hadir'), 'telat' => $rows->sum('telat'), 'izin' => $rows->sum('izin'),
                'belum_in' => $rows->sum('belum_in'), 'hc' => $rows->sum('hc'), 'target_hc' => $rows->sum('target_hc'),
                'wo' => $rows->sum('wo'), 'km' => $rows->sum('km'),
            ],
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    /** Excel berisi baris yang sama dengan tabel: periode, kontrak, pencarian, dan filter kolom yang sedang dipakai. */
    public function export(Request $request): BinaryFileResponse
    {
        $data = $this->load($request);
        $period = $data['allDates'] ? 'Semua tanggal' : CarbonImmutable::parse($data['from'])->translatedFormat('d M Y').' sampai '.CarbonImmutable::parse($data['to'])->translatedFormat('d M Y');
        $scope = SalesScope::isLimited($request->user()) ? 'Sales di bawah PIC '.$request->user()->picName() : 'Semua sales';

        $columns = [
            ['No', X::CELL, 5], ['Nama sales', X::CELL, 24], ['Username', X::CELL_TEXT, 16], ['Kontrak', X::CELL, 11], ['PIC', X::CELL, 18],
            ['Stasiun', X::CELL, 22], ['Provinsi', X::CELL, 16], ['Belum clock-in (hari)', X::CELL, 12], ['Izin (hari)', X::CELL, 10],
            ['Hadir', X::CELL, 9], ['Tepat waktu', X::CELL, 10], ['Terlambat', X::CELL, 10], ['Belum clock-out', X::CELL, 11], ['Lengkap', X::CELL, 10],
            ['Clock-out susulan', X::CELL, 11], ['Jarak rute GPS (km)', X::CELL, 12], ['Target visit', X::CELL, 10], ['ODP plan', X::CELL, 10], ['ODP evidence', X::CELL, 11],
            ['Rumah dikunjungi', X::CELL, 11], ['Realisasi WO', X::CELL, 11], ['Target HC', X::CELL, 10], ['Realisasi HC', X::CELL, 11],
            ['Ditolak', X::CELL, 9], ['Prospek', X::CELL, 9],
        ];

        return SheetExport::download(
            'rekap-akumulasi-'.($data['allDates'] ? 'semua' : $data['from'].'-sd-'.$data['to']).'-'.SheetExport::stamp().'.xlsx',
            'Rekap',
            'Rekap Akumulasi',
            "{$period} · {$data['days']} hari · {$scope}",
            'Satu baris untuk satu sales. Lengkap: hari dengan clock-in dan clock-out, termasuk clock-out susulan. Rumah, WO, HC, dan ditolak dihitung dari data rumah di Kunjungan ODP. Isi mengikuti filter yang sedang dipakai di layar.',
            $columns,
            $data['rows']->values()->map(fn (array $r, int $i) => [
                $i + 1, $r['user']->name, $r['user']->username, $r['user']->status, $r['user']->pic,
                $r['user']->stasiun, $r['user']->provinsi, $r['belum_in'], $r['izin'],
                $r['hadir'], $r['tepat'], $r['telat'], $r['belum_out'], $r['lengkap'],
                $r['susulan'], round((float) $r['km'], 2), $r['target_visit'], $r['odp_plan'], $r['odp_aktual'],
                $r['rumah'], $r['wo'], $r['target_hc'], $r['hc'], $r['ditolak'], $r['prospek'],
            ]),
        );
    }

    /**
     * Periode, filter, dan hasil rekap untuk layar dan Excel.
     *
     * @return array{from: ?string, to: ?string, allDates: bool, search: string, status: ?string, days: int, all: Collection<int, array<string, mixed>>, rows: Collection<int, array<string, mixed>>}
     */
    private function load(Request $request): array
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

        return [
            'from' => $from, 'to' => $to, 'allDates' => $all, 'search' => $search, 'status' => $status,
            'days' => $result['days'],
            'all' => $rows,
            'rows' => ColumnFilter::collection($rows, [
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
                'rumah' => fn (array $r) => $r['rumah'],
                'wo' => fn (array $r) => $r['wo'],
                'target_hc' => fn (array $r) => $r['target_hc'],
                'hc' => fn (array $r) => $r['hc'],
                'ditolak' => fn (array $r) => $r['ditolak'],
            ]),
        ];
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
