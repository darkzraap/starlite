<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\AttendanceExport;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\SalesScope;
use App\Support\WhatsAppReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pemantauan absensi per tanggal (tab Attendance Harian dan Belum Clock-In di aplikasi lama).
 * PIC hanya melihat sales di bawahnya; Admin dan Super Admin melihat semua.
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
        $data = $this->daily($request);

        return view('attendance.index', [
            'date' => $data['date'],
            'filter' => $data['filter'],
            'search' => $data['search'],
            'rows' => Pagination::of($data['rows']),
            'counts' => $data['counts'],
            'picByUsername' => $data['picByUsername'],
            'waText' => WhatsAppReport::attendance($data['statusRows'], $data['picByUsername']->all(), $data['date']),
            'stats' => $data['stats'],
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    /** Excel Attendance Harian: baris yang sama dengan tabel di layar (tanggal, status, pencarian, filter kolom), tanpa halaman. */
    public function export(Request $request): BinaryFileResponse
    {
        $data = $this->daily($request);
        $missing = $this->missingFor($data['date'], $data['sales']);
        $km = GpsTrack::query()->whereIn('attendance_legacy_id', $data['rows']->pluck('legacy_id'))->pluck('total_jarak_km', 'attendance_legacy_id');

        $path = tempnam(sys_get_temp_dir(), 'absen');
        (new AttendanceExport)->save($path, [
            'date' => $data['date'],
            'rows' => $data['rows'],
            'missing' => $missing,
            'stats' => $data['stats'],
            'picByUsername' => $data['picByUsername'],
            'km' => $km,
            'scope' => SalesScope::isLimited($request->user()) ? 'Sales di bawah PIC '.$request->user()->picName() : 'Semua sales',
            'filters' => $this->filterSummary($data),
            'by' => $request->user()->name,
        ]);

        return response()->download($path, AttendanceExport::filename($data['date']), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Data Attendance Harian untuk layar dan Excel.
     *
     * @return array{date: CarbonImmutable, sales: Collection<int, User>, filter: string, search: string, statusRows: Collection<int, Attendance>, rows: Collection<int, Attendance>, counts: array<string, int>, picByUsername: Collection<string, ?string>, stats: array<string, int>}
     */
    private function daily(Request $request): array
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

        $statusRows = $records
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

        return [
            'date' => $date,
            'sales' => $sales,
            'filter' => $filter,
            'search' => $search,
            'statusRows' => $statusRows,
            'rows' => ColumnFilter::collection($statusRows, [
                'sales' => fn (Attendance $a) => $a->nama_sales.' '.$a->username,
                'pic' => fn (Attendance $a) => $picByUsername[strtolower($a->username)] ?? '',
                'masuk' => fn (Attendance $a) => substr((string) $a->jam_in, 0, 5),
                'status' => fn (Attendance $a) => $this->statusText($a),
                'pulang' => fn (Attendance $a) => substr((string) $a->jam_out, 0, 5),
                'stasiun_plan' => fn (Attendance $a) => $a->stasiun_in ?: $a->stasiun,
                'wilayah_plan' => fn (Attendance $a) => $a->visit_kemana_in,
                'target_visit' => fn (Attendance $a) => $a->target_visit,
                'target_hc' => fn (Attendance $a) => $a->target_closing_hc,
                'odp_plan' => fn (Attendance $a) => $a->odpPlan()->pluck('kode')->push($a->odpPlan()->count().' ODP')->all(),
                'stasiun_aktual' => fn (Attendance $a) => $a->stasiun_out.' '.$a->visit_kemana_out,
                'rumah' => fn (Attendance $a) => $a->odpHouses()->count() ?: null,
                'wo' => fn (Attendance $a) => $a->aktual_wo,
                'hc' => fn (Attendance $a) => $a->aktual_hc,
                'ditolak' => fn (Attendance $a) => $a->aktual_ditolak,
                'cid' => fn (Attendance $a) => $a->odpHouses()->pluck('cid')->push($a->cid_list)->filter()->implode(' '),
                'odp_aktual' => fn (Attendance $a) => $a->odpDone()->pluck('kode')->push($a->odpDone()->count().' ODP')
                    ->when($a->odp_skip_reason, fn ($c) => $c->push('Tidak berkunjung '.$a->odp_skip_reason))->all(),
            ]),
            'counts' => $counts,
            'picByUsername' => $picByUsername,
            'stats' => [
                'sales' => $sales->count(),
                'hadir' => $counts['semua'],
                'telat' => $counts['telat'],
                'belumIn' => $sales->reject(fn (User $s) => in_array(strtolower($s->username), $presentUsernames, true)
                    || $izinToday->contains(strtolower($s->username)))->count(),
                'belumOut' => $counts['belum-out'],
                'izin' => $izinToday->count(),
                // Sales yang sudah mengirim evidence minimal 1 ODP, dan yang hanya mengisi alasan tidak berkunjung.
                'evidence' => $records->filter(fn (Attendance $a) => $a->odpDone()->isNotEmpty())->count(),
                'alasan' => $records->filter(fn (Attendance $a) => filled($a->odp_skip_reason) && $a->odpDone()->isEmpty())->count(),
            ],
        ];
    }

    /**
     * Keterangan filter yang dipakai, ditulis di file supaya pembaca tahu isinya tidak selalu semua sales.
     *
     * @param  array{filter: string, search: string}  $data
     * @return list<string>
     */
    private function filterSummary(array $data): array
    {
        $lines = [];
        if ($data['filter'] !== 'semua') {
            $lines[] = 'Status: '.self::FILTERS[$data['filter']];
        }
        if ($data['search'] !== '') {
            $lines[] = 'Pencarian: '.$data['search'];
        }
        foreach (ColumnFilter::terms() as $key => $term) {
            $lines[] = 'Filter kolom '.str_replace('_', ' ', $key).': '.$term;
        }

        return $lines;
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
            ->with('odpVisits.houses')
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
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'tanggal' => ColumnFilter::date('tanggal'),
                'sales' => ['nama_sales', 'username', 'status_sales'],
                'provinsi' => 'provinsi',
                'stasiun' => ['stasiun_in', 'stasiun', 'visit_kemana_in'],
                'masuk' => 'jam_in',
                'status' => ColumnFilter::labels(self::statusConditions()),
                'pulang' => 'jam_out',
                'target_hc' => 'target_closing_hc',
                'wo' => 'aktual_wo',
                'hc' => 'aktual_hc',
                'ditolak' => 'aktual_ditolak',
                'odp_plan' => fn ($q, $term) => $q->whereHas('odpVisits', fn ($v) => $v->where('planned', true)->where('kode', 'like', ColumnFilter::like($term))),
                'odp_aktual' => fn ($q, $term) => $q->where(fn ($w) => $w
                    ->whereHas('odpVisits', fn ($v) => $v->whereNull('removed_at')->whereNotNull('evidence_at')->where('kode', 'like', ColumnFilter::like($term)))
                    ->orWhere('odp_skip_reason', 'like', ColumnFilter::like($term))
                    ->when(str_contains('tidak berkunjung', mb_strtolower($term)), fn ($q) => $q->orWhereNotNull('odp_skip_reason'))),
            ]))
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
        $missing = $this->missingFor($date, $sales);

        return view('attendance.missing', [
            'date' => $date,
            'missing' => Pagination::of(ColumnFilter::collection($missing, [
                'sales' => fn (array $row) => $row['user']->name.' '.$row['user']->username,
                'stasiun' => fn (array $row) => $row['user']->stasiun,
                'provinsi' => fn (array $row) => $row['user']->provinsi,
                'pic' => fn (array $row) => $row['user']->pic,
                'status' => fn (array $row) => match (true) {
                    $row['leave']?->status === 'Approved' => 'Izin: '.$row['leave']->jenis,
                    $row['leave'] !== null => 'Belum clock-in Izin menunggu PIC',
                    default => 'Belum clock-in',
                },
            ])),
            'waText' => WhatsAppReport::missing($missing, $date),
            'salesCount' => $sales->count(),
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    /**
     * Sales yang belum clock-in pada tanggal itu, dengan izinnya bila ada. Yang izin disetujui di urutan akhir.
     *
     * @return Collection<int, array{user: User, leave: ?LeaveRequest}>
     */
    private function missingFor(CarbonImmutable $date, Collection $sales): Collection
    {
        $present = $this->recordsFor($date, $sales)->map(fn ($a) => strtolower($a->username))->all();
        $leaves = $this->leavesFor($date, $sales)->keyBy(fn ($l) => strtolower($l->username));

        return $sales
            ->reject(fn (User $s) => in_array(strtolower($s->username), $present, true))
            ->map(fn (User $s) => ['user' => $s, 'leave' => $leaves[strtolower($s->username)] ?? null])
            ->sortBy(fn ($row) => [$row['leave']?->status === 'Approved' ? 1 : 0, $row['user']->stasiun, $row['user']->name])
            ->values();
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
            ->with('odpVisits.houses')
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

    /**
     * Syarat query untuk tiap label status di tabel (partials/attendance-status), untuk filter kolom Status.
     *
     * @return array<string, \Closure(Builder): mixed>
     */
    private static function statusConditions(): array
    {
        return [
            'Belum clock-in' => fn ($q) => $q->whereNull('jam_in'),
            'Terlambat' => fn ($q) => $q->whereNotNull('jam_in')->where('status_in', 'Late'),
            'Tepat waktu' => fn ($q) => $q->whereNotNull('jam_in')->where(fn ($w) => $w->whereNull('status_in')->orWhere('status_in', '!=', 'Late')),
            'Belum clock-out' => fn ($q) => $q->whereNotNull('jam_in')->whereNull('jam_out'),
            'Clock-out susulan' => fn ($q) => $q->where('status_out', Attendance::OUT_LATE),
        ];
    }

    /** Teks status yang tampil di tabel (partials/attendance-status), untuk filter kolom Status. */
    private function statusText(Attendance $a): string
    {
        $in = ! $a->jam_in ? 'Belum clock-in' : ($this->isLate($a) ? 'Terlambat' : 'Tepat waktu');

        return $in.($a->jam_in && ! $a->jam_out ? ' Belum clock-out' : '').($a->isLateOut() ? ' Clock-out susulan' : '');
    }

    private function isLate(Attendance $a): bool
    {
        return strcasecmp((string) $a->status_in, 'Late') === 0;
    }
}
