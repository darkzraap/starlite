<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\LeaveRequest;
use App\Models\OdpHouse;
use App\Models\User;
use App\Services\RekapService;
use App\Support\PicMatcher;
use App\Support\SalesScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Ringkasan semua sales dalam satu rentang tanggal: isinya sama dengan pop up Detail per sales di Attendance Harian
 * (kehadiran, ODP, rumah, WO, HC dengan CID, prospek, tidak berminat), dijumlahkan, ditambah grafik per hari dan per sales.
 * Angka WO, HC, dan ditolak memakai kolom aktual absensi, sama dengan Rekap Akumulasi, supaya kedua halaman selalu cocok.
 */
class SalesOverviewController extends Controller
{
    /** Pilihan rentang cepat di atas halaman. */
    public const PRESETS = ['hari-ini' => 'Hari ini', '7-hari' => '7 hari', '30-hari' => '30 hari', 'bulan-ini' => 'Bulan ini', 'bulan-lalu' => 'Bulan lalu'];

    /** Rentang terpanjang, supaya grafik per hari tetap terbaca dan halaman tetap cepat. */
    public const MAX_DAYS = 92;

    public function __invoke(Request $request, RekapService $rekap): View
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        [$from, $to, $preset, $clamped] = $this->range($request, $today);

        $scoped = SalesScope::isLimited($request->user());
        $pics = $scoped ? [] : User::picNames();
        $pic = in_array($request->query('pic'), $pics, true) ? (string) $request->query('pic') : null;
        $sales = SalesScope::for($request->user())
            ->when($pic, fn (Collection $c) => $c->filter(fn (User $s) => PicMatcher::matches($s->pic, $pic))->values());
        $usernames = $sales->map(fn (User $s) => strtolower($s->username))->all();

        $logs = Attendance::query()
            ->with('odpVisits.houses')
            ->whereIn(DB::raw('LOWER(username)'), $usernames ?: [''])
            ->whereDate('tanggal', '>=', $from->toDateString())
            ->whereDate('tanggal', '<=', $to->toDateString())
            ->orderBy('tanggal')->orderBy('jam_in')
            ->get();

        $perSales = $rekap->summarize($sales, $from->toDateString(), $to->toDateString())['rows'];
        $totals = collect(['hadir', 'tepat', 'telat', 'belum_out', 'susulan', 'izin', 'izin_pending', 'belum_in', 'target_visit', 'target_hc', 'rumah', 'wo', 'hc', 'ditolak', 'prospek', 'odp_plan', 'odp_aktual', 'km'])
            ->mapWithKeys(fn (string $key) => [$key => $perSales->sum($key)])->all();

        // Rumah beserta tanggal, sales, ODP, dan nomornya (Rumah 1, 2, ...), sama dengan yang dilihat sales.
        $houses = $logs->flatMap(fn (Attendance $a) => $a->odpActive()->flatMap(fn (AttendanceOdp $v) => $v->houses->values()
            ->map(fn (OdpHouse $h, int $i) => ['house' => $h, 'attendance' => $a, 'kode' => $v->kode, 'no' => $i + 1])));

        return view('attendance.overview', [
            'from' => $from,
            'to' => $to,
            'preset' => $preset,
            'clamped' => $clamped,
            'today' => $today,
            'scoped' => $scoped,
            'pics' => $pics,
            'pic' => $pic,
            'salesCount' => $sales->count(),
            'activeSales' => $perSales->filter(fn (array $r) => $r['hadir'] > 0)->count(),
            'totals' => $totals,
            'perSales' => $perSales->sortBy([['hc', 'desc'], ['wo', 'desc'], ['hadir', 'desc']])->values(),
            'daily' => $this->daily($logs, $sales, $from, $to),
            'houseSplit' => [
                'tidak_berminat' => $houses->filter(fn (array $e) => $e['house']->tolak === OdpHouse::TIDAK_BERMINAT)->count(),
                'prospek' => $houses->filter(fn (array $e) => $e['house']->tolak === OdpHouse::PROSPEK)->count(),
            ],
            'closings' => $houses->filter(fn (array $e) => in_array($e['house']->hasil, OdpHouse::WITH_CID, true))->values(),
            'prospects' => $houses->filter(fn (array $e) => $e['house']->tolak === OdpHouse::PROSPEK)
                ->sortBy(fn (array $e) => $e['house']->tanggal_kembali?->toDateString() ?? '9999')->values(),
            'refusals' => $houses->filter(fn (array $e) => $e['house']->tolak === OdpHouse::TIDAK_BERMINAT)->values(),
            'skipped' => $logs->filter(fn (Attendance $a) => filled($a->odp_skip_reason))->values(),
        ]);
    }

    /**
     * Rentang dari pilihan cepat, atau dari isian dari/sampai. Bawaan: 7 hari terakhir sampai hari ini.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ?string, 3: bool}
     */
    private function range(Request $request, CarbonImmutable $today): array
    {
        $preset = (string) $request->query('rentang');
        $from = $this->date($request->query('dari'));
        $to = $this->date($request->query('sampai'));

        if (! array_key_exists($preset, self::PRESETS)) {
            $preset = ($from || $to) ? null : '7-hari';
        }
        [$from, $to] = match ($preset) {
            'hari-ini' => [$today, $today],
            '7-hari' => [$today->subDays(6), $today],
            '30-hari' => [$today->subDays(29), $today],
            'bulan-ini' => [$today->startOfMonth(), $today],
            'bulan-lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$from ?? ($to ?? $today)->subDays(6), $to ?? $today],
        };
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        $clamped = $from->diffInDays($to) + 1 > self::MAX_DAYS;
        if ($clamped) {
            $from = $to->subDays(self::MAX_DAYS - 1);
        }

        return [$from, $to, $preset, $clamped];
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            ? CarbonImmutable::parse($value, 'Asia/Jakarta')->startOfDay()
            : null;
    }

    /**
     * Angka per hari untuk grafik: kehadiran (tepat waktu, terlambat, izin, belum clock-in) dan hasil rumah (HC, WO, ditolak).
     * Belum clock-in dihitung seperti Rekap Akumulasi: sales yang tidak hadir dan tidak izin di hari itu.
     *
     * @param  Collection<int, Attendance>  $logs
     * @param  Collection<int, User>  $sales
     * @return list<array{date: CarbonImmutable, tepat: int, telat: int, izin: int, belum: int, hc: int, wo: int, ditolak: int}>
     */
    private function daily(Collection $logs, Collection $sales, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $usernames = $sales->map(fn (User $s) => strtolower($s->username))->all();
        $byDate = $logs->groupBy(fn (Attendance $a) => $a->tanggal->toDateString());
        $attended = $logs->map(fn (Attendance $a) => strtolower($a->username).'|'.$a->tanggal->toDateString())->flip();

        $izin = [];
        LeaveRequest::query()->where('status', 'Approved')->get()
            ->filter(fn (LeaveRequest $l) => in_array(strtolower($l->username), $usernames, true))
            ->each(function (LeaveRequest $l) use (&$izin, $attended, $from, $to) {
                foreach ($l->tanggal_izin ?? [] as $d) {
                    if ($d >= $from->toDateString() && $d <= $to->toDateString() && ! $attended->has(strtolower($l->username).'|'.$d)) {
                        $izin[$d][strtolower($l->username)] = true;
                    }
                }
            });

        $days = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $rows = $byDate->get($key, collect());
            $present = $rows->map(fn (Attendance $a) => strtolower($a->username))->unique()->count();
            $onLeave = count($izin[$key] ?? []);
            // Selain Terlambat dihitung tepat waktu (termasuk clock-in manual), supaya batangnya sama dengan jumlah hadir.
            $late = $rows->filter(fn (Attendance $a) => strcasecmp((string) $a->status_in, 'Late') === 0)->count();
            $days[] = [
                'date' => $day,
                'tepat' => $rows->count() - $late,
                'telat' => $late,
                'izin' => $onLeave,
                'belum' => max(0, count($usernames) - $present - $onLeave),
                'hc' => (int) $rows->sum('aktual_hc'),
                'wo' => (int) $rows->sum('aktual_wo'),
                'ditolak' => (int) $rows->sum('aktual_ditolak'),
            ];
        }

        return $days;
    }
}
