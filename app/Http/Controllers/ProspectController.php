<?php

namespace App\Http\Controllers;

use App\Models\OdpHouse;
use App\Models\User;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\SalesScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Prospek rumah: rumah yang menolak tetapi masih mungkin berlangganan (Ditolak · Prospek),
 * lengkap dengan kontak, tanggal visit kembali, ODP, sales yang mencatat, dan titik lokasinya. Satu baris per rumah.
 * Urutan: visit kembali yang paling dekat (hari ini, lalu hari-hari berikutnya) di atas, lalu yang sudah terlewat, lalu yang belum dijadwalkan.
 */
class ProspectController extends Controller
{
    /** Pilihan jadwal visit kembali di atas tabel. */
    public const SCHEDULES = ['semua' => 'Semua', 'hari-ini' => 'Hari ini', 'minggu' => '7 hari ke depan', 'terlewat' => 'Terlewat', 'tanpa' => 'Belum dijadwalkan'];

    /** Pilihan status follow up di atas tabel. */
    public const FOLLOW_UPS = ['semua' => 'Semua', 'belum' => 'Belum di-follow up', 'sudah' => 'Sudah di-follow up'];

    public function __invoke(Request $request): View
    {
        $usernames = SalesScope::for($request->user())->map(fn (User $s) => strtolower($s->username))->all();
        $from = $this->isoDate($request->query('dari'));
        $to = $this->isoDate($request->query('sampai'));
        $search = trim((string) $request->query('q'));
        $schedule = array_key_exists((string) $request->query('jadwal'), self::SCHEDULES) ? (string) $request->query('jadwal') : 'semua';
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $revisit = 'odp_houses.tanggal_kembali';

        $query = OdpHouse::query()
            ->join('attendance_odps as v', 'v.id', '=', 'odp_houses.attendance_odp_id')
            ->join('attendances as a', 'a.id', '=', 'v.attendance_id')
            ->where('odp_houses.hasil', OdpHouse::DITOLAK)
            ->where('odp_houses.tolak', OdpHouse::PROSPEK)
            ->whereIn(DB::raw('LOWER(a.username)'), $usernames ?: [''])
            ->when($from, fn ($q) => $q->whereDate('a.tanggal', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('a.tanggal', '<=', $to))
            ->when($search !== '', fn ($q) => $q->where(function (Builder $w) use ($search) {
                $like = ColumnFilter::like($search);
                foreach (['odp_houses.nama', 'odp_houses.no_hp', 'odp_houses.alamat', 'odp_houses.catatan', 'v.kode', 'a.nama_sales', 'a.username'] as $column) {
                    $w->orWhere($column, 'like', $like);
                }
            }))
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'kembali' => ColumnFilter::date($revisit),
                'tanggal' => ColumnFilter::date('a.tanggal'),
                'prospek' => ['odp_houses.nama', 'odp_houses.alamat'],
                'no_hp' => 'odp_houses.no_hp',
                'catatan' => 'odp_houses.catatan',
                'odp' => ['v.kode', 'v.stasiun'],
                'sales' => ['a.nama_sales', 'a.username'],
            ]));

        $followUp = array_key_exists((string) $request->query('fu'), self::FOLLOW_UPS) ? (string) $request->query('fu') : 'semua';
        $followUps = [
            'semua' => fn ($q) => $q,
            'belum' => fn ($q) => $q->whereNull('odp_houses.followed_up_at'),
            'sudah' => fn ($q) => $q->whereNotNull('odp_houses.followed_up_at'),
        ];
        $followUpCounts = collect($followUps)->map(fn ($apply) => $apply(clone $query)->count())->all();
        $followUps[$followUp]($query);

        $schedules = [
            'semua' => fn ($q) => $q,
            'hari-ini' => fn ($q) => $q->whereDate($revisit, $today->toDateString()),
            'minggu' => fn ($q) => $q->whereDate($revisit, '>=', $today->toDateString())->whereDate($revisit, '<=', $today->addDays(7)->toDateString()),
            'terlewat' => fn ($q) => $q->whereDate($revisit, '<', $today->toDateString()),
            'tanpa' => fn ($q) => $q->whereNull($revisit),
        ];
        $scheduleCounts = collect($schedules)->map(fn ($apply) => $apply(clone $query)->count())->all();

        // Visit kembali terdekat mulai hari ini, beserta prospek yang dijadwalkan di tanggal itu.
        $nextDate = (clone $query)->whereDate($revisit, '>=', $today->toDateString())->min($revisit);
        $next = $nextDate ? [
            'date' => CarbonImmutable::parse($nextDate),
            'rows' => (clone $query)->whereDate($revisit, CarbonImmutable::parse($nextDate)->toDateString())
                ->orderBy('odp_houses.id')->get(['odp_houses.nama', 'a.nama_sales']),
        ] : null;

        $schedules[$schedule]($query);

        // Ringkasan dari semua baris yang cocok dengan filter, bukan hanya halaman ini.
        $summary = [
            'prospek' => (clone $query)->count(),
            'sales' => (clone $query)->distinct()->count(DB::raw('LOWER(a.username)')),
            'odp' => (clone $query)->distinct()->count('v.id'),
            'berlokasi' => (clone $query)->whereNotNull('odp_houses.lat')->count(),
        ];

        // Nomor rumah di ODP-nya (Rumah 1, 2, ...), sama dengan yang dilihat sales.
        $number = DB::table('odp_houses as h2')->selectRaw('COUNT(*)')
            ->whereColumn('h2.attendance_odp_id', 'odp_houses.attendance_odp_id')
            ->whereColumn('h2.id', '<=', 'odp_houses.id');

        $rows = $query
            ->select('odp_houses.*', 'v.kode', 'v.stasiun as odp_stasiun', 'a.tanggal', 'a.nama_sales', 'a.username', 'a.provinsi')
            ->selectSub($number, 'nomor')
            ->orderByRaw("CASE WHEN {$revisit} IS NULL THEN 2 WHEN {$revisit} >= ? THEN 0 ELSE 1 END", [$today->toDateString()])
            ->orderByRaw("CASE WHEN {$revisit} >= ? THEN {$revisit} END ASC", [$today->toDateString()])
            ->orderByDesc($revisit)
            ->orderByDesc('a.tanggal')->orderByDesc('odp_houses.id')
            ->paginate(Pagination::PER_PAGE)->withQueryString();

        return view('attendance.prospects', [
            'rows' => $rows,
            'summary' => $summary,
            'from' => $from, 'to' => $to, 'search' => $search,
            'followUp' => $followUp, 'followUpCounts' => $followUpCounts, 'schedule' => $schedule, 'scheduleCounts' => $scheduleCounts, 'next' => $next, 'today' => $today,
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    private function isoDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
