<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Pagination;
use App\Support\SalesScope;
use App\Support\WhatsAppReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pemantauan absensi per tanggal (tab Attendance Harian dan Belum Clock-In di aplikasi lama).
 * PIC hanya melihat sales di bawahnya; Admin, Site Manager, dan Super Admin melihat semua.
 */
class AttendanceController extends Controller
{
    public const FILTERS = [
        'semua' => 'Semua',
        'tepat' => 'Tepat waktu',
        'telat' => 'Terlambat',
        'belum-out' => 'Belum clock-out',
    ];

    public function index(Request $request): View
    {
        [$date, $sales] = $this->context($request);
        $filter = array_key_exists($request->query('status'), self::FILTERS) ? $request->query('status') : 'semua';
        $search = trim((string) $request->query('q'));

        $records = $this->recordsFor($date, $sales);
        $leaves = $this->leavesFor($date, $sales);
        $picByUsername = $sales->mapWithKeys(fn (User $s) => [strtolower($s->username) => $s->pic]);

        $counts = [
            'semua' => $records->count(),
            'tepat' => $records->filter(fn ($a) => $a->jam_in && ! $this->isLate($a))->count(),
            'telat' => $records->filter(fn ($a) => $this->isLate($a))->count(),
            'belum-out' => $records->filter(fn ($a) => $a->jam_in && ! $a->jam_out)->count(),
        ];

        $rows = $records
            ->filter(fn ($a) => match ($filter) {
                'tepat' => $a->jam_in && ! $this->isLate($a),
                'telat' => $this->isLate($a),
                'belum-out' => $a->jam_in && ! $a->jam_out,
                default => true,
            })
            ->filter(fn ($a) => $search === '' || str_contains(
                mb_strtolower($a->nama_sales.' '.$a->username.' '.$a->stasiun.' '.$a->stasiun_in.' '.($picByUsername[strtolower($a->username)] ?? '')),
                mb_strtolower($search),
            ))
            ->sortBy([['jam_in', 'asc'], ['nama_sales', 'asc']])
            ->values();

        $presentUsernames = $records->map(fn ($a) => strtolower($a->username))->all();
        $izinToday = $leaves->where('status', 'Approved')->map(fn ($l) => strtolower($l->username))->unique();

        return view('attendance.index', [
            'date' => $date,
            'filter' => $filter,
            'search' => $search,
            'rows' => Pagination::of($rows),
            'counts' => $counts,
            'picByUsername' => $picByUsername,
            'waText' => WhatsAppReport::attendance($rows, $picByUsername->all(), $date),
            'stats' => [
                'sales' => $sales->count(),
                'hadir' => $counts['semua'],
                'telat' => $counts['telat'],
                'belumIn' => $sales->reject(fn (User $s) => in_array(strtolower($s->username), $presentUsernames, true)
                    || $izinToday->contains(strtolower($s->username)))->count(),
                'belumOut' => $counts['belum-out'],
                'izin' => $izinToday->count(),
            ],
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    /** Seluruh riwayat absensi (tab Semua Database di aplikasi lama), dengan filter dan halaman. */
    public function all(Request $request): View
    {
        $sales = SalesScope::for($request->user());
        $usernames = $sales->map(fn (User $s) => strtolower($s->username))->all();
        $picByUsername = $sales->mapWithKeys(fn (User $s) => [strtolower($s->username) => $s->pic]);

        $from = $this->isoDate($request->query('dari'));
        $to = $this->isoDate($request->query('sampai'));
        $search = trim((string) $request->query('q'));
        $statusIn = in_array($request->query('masuk'), ['On Time', 'Late'], true) ? $request->query('masuk') : null;
        $out = in_array($request->query('pulang'), ['selesai', 'belum'], true) ? $request->query('pulang') : null;

        $query = Attendance::query()
            ->whereIn(DB::raw('LOWER(username)'), $usernames ?: [''])
            ->when($from, fn ($q) => $q->whereDate('tanggal', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('tanggal', '<=', $to))
            ->when($statusIn, fn ($q) => $q->where('status_in', $statusIn))
            ->when($out === 'selesai', fn ($q) => $q->whereNotNull('jam_out'))
            ->when($out === 'belum', fn ($q) => $q->whereNull('jam_out'))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $w->where('nama_sales', 'like', $like)->orWhere('username', 'like', $like)
                    ->orWhere('stasiun', 'like', $like)->orWhere('stasiun_in', 'like', $like)
                    ->orWhere('provinsi', 'like', $like);
            }))
            ->orderByDesc('tanggal')->orderByDesc('jam_in')->orderByDesc('id');

        return view('attendance.all', [
            'rows' => $query->paginate(Pagination::PER_PAGE)->withQueryString(),
            'picByUsername' => $picByUsername,
            'from' => $from, 'to' => $to, 'search' => $search, 'statusIn' => $statusIn, 'out' => $out,
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    private function isoDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    public function missing(Request $request): View
    {
        [$date, $sales] = $this->context($request);
        $present = $this->recordsFor($date, $sales)->map(fn ($a) => strtolower($a->username))->all();
        $leaves = $this->leavesFor($date, $sales)->keyBy(fn ($l) => strtolower($l->username));

        $missing = $sales
            ->reject(fn (User $s) => in_array(strtolower($s->username), $present, true))
            ->map(fn (User $s) => ['user' => $s, 'leave' => $leaves[strtolower($s->username)] ?? null])
            ->sortBy(fn ($row) => [$row['leave']?->status === 'Approved' ? 1 : 0, $row['user']->stasiun, $row['user']->name])
            ->values();

        return view('attendance.missing', [
            'date' => $date,
            'missing' => Pagination::of($missing),
            'waText' => WhatsAppReport::missing($missing, $date),
            'salesCount' => $sales->count(),
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: Collection<int, User>} */
    private function context(Request $request): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        try {
            $date = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', $request->query('date'), 'Asia/Jakarta') : $today;
        } catch (\Throwable) {
            $date = $today;
        }

        return [$date ?: $today, SalesScope::for($request->user())];
    }

    /** Absensi pada tanggal itu, hanya untuk akun sales yang terlihat oleh viewer (seperti validUsernamesSet di Code.gs). */
    private function recordsFor(CarbonImmutable $date, Collection $sales): Collection
    {
        $usernames = $sales->map(fn (User $s) => strtolower($s->username))->all();

        return Attendance::query()
            ->whereDate('tanggal', $date->toDateString())
            ->get()
            ->filter(fn (Attendance $a) => in_array(strtolower($a->username), $usernames, true))
            ->values();
    }

    /** Izin yang mencakup tanggal itu (disetujui atau menunggu), untuk sales yang terlihat. */
    private function leavesFor(CarbonImmutable $date, Collection $sales): Collection
    {
        $usernames = $sales->map(fn (User $s) => strtolower($s->username))->all();

        return LeaveRequest::query()
            ->whereIn('status', ['Approved', 'Pending'])
            ->whereJsonContains('tanggal_izin', $date->toDateString())
            ->orderByRaw("CASE WHEN status = 'Approved' THEN 0 ELSE 1 END")
            ->get()
            ->filter(fn ($l) => in_array(strtolower($l->username), $usernames, true))
            ->unique(fn ($l) => strtolower($l->username))
            ->values();
    }

    private function isLate(Attendance $a): bool
    {
        return strcasecmp((string) $a->status_in, 'Late') === 0;
    }
}
