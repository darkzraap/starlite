<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\OdpHouse;
use App\Models\User;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\SalesScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Histori kunjungan ODP: satu baris per sales per tanggal yang punya kunjungan ODP aktual (ber-evidence)
 * atau alasan tidak berkunjung. Datanya dari riwayat absensi, jadi tetap ada walau ODP Track dihapus.
 */
class OdpHistoryController extends Controller
{
    public function __invoke(Request $request): View
    {
        $usernames = SalesScope::for($request->user())->map(fn (User $s) => strtolower($s->username))->all();
        $from = $this->isoDate($request->query('dari'));
        $to = $this->isoDate($request->query('sampai'));
        $search = trim((string) $request->query('q'));
        $done = fn ($v) => $v->whereNull('removed_at')->whereNotNull('evidence_at');

        $query = Attendance::query()
            ->whereIn(DB::raw('LOWER(username)'), $usernames ?: [''])
            ->where(fn (Builder $q) => $q->whereHas('odpVisits', $done)->orWhereNotNull('odp_skip_reason'))
            ->when($from, fn ($q) => $q->whereDate('tanggal', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('tanggal', '<=', $to))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search, $done) {
                $like = ColumnFilter::like($search);
                $w->where('nama_sales', 'like', $like)->orWhere('username', 'like', $like)
                    ->orWhereHas('odpVisits', fn ($v) => $done($v)->where('kode', 'like', $like));
            }))
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'tanggal' => ColumnFilter::date('tanggal'),
                'sales' => ['nama_sales', 'username'],
                'odp' => fn ($q, $term) => $q->where(fn ($w) => $w
                    ->whereHas('odpVisits', fn ($v) => $done($v)->where('kode', 'like', ColumnFilter::like($term)))
                    ->orWhere('odp_skip_reason', 'like', ColumnFilter::like($term))
                    ->when(str_contains('tidak berkunjung', mb_strtolower($term)), fn ($q) => $q->orWhereNotNull('odp_skip_reason'))),
                'wo' => 'aktual_wo',
                'hc' => 'aktual_hc',
                'ditolak' => 'aktual_ditolak',
            ]));

        // Ringkasan dari semua baris yang cocok dengan filter, bukan hanya halaman ini.
        $ids = (clone $query)->select('attendances.id');
        $visitIds = AttendanceOdp::query()->whereIn('attendance_id', $ids)->tap($done)->select('id');
        $summary = [
            'visits' => AttendanceOdp::query()->whereIn('attendance_id', $ids)->tap($done)->count(),
            'sales' => (int) (clone $query)->selectRaw('COUNT(DISTINCT LOWER(username)) as total')->value('total'),
            'rumah' => OdpHouse::query()->whereIn('attendance_odp_id', $visitIds)->count(),
            'wo' => (int) (clone $query)->sum('aktual_wo'),
            'hc' => (int) (clone $query)->sum('aktual_hc'),
            'ditolak' => (int) (clone $query)->sum('aktual_ditolak'),
            'prospek' => OdpHouse::query()->whereIn('attendance_odp_id', $visitIds)->where('tolak', OdpHouse::PROSPEK)->count(),
            'skipped' => (clone $query)->whereNotNull('odp_skip_reason')->whereDoesntHave('odpVisits', $done)->count(),
        ];

        $rows = $query->with('odpVisits.houses')
            ->withCount(['odpVisits as visits_count' => $done])
            ->orderByDesc('tanggal')->orderBy('nama_sales')->orderBy('id')
            ->paginate(Pagination::PER_PAGE)->withQueryString();

        return view('attendance.odp-history', [
            'rows' => $rows,
            'summary' => $summary,
            'from' => $from, 'to' => $to, 'search' => $search,
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    private function isoDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
