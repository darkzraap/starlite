<?php

namespace App\Http\Controllers;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Peta semua ODP yang punya koordinat. Tiap titik diwarnai sesuai komposisi status port di dalamnya.
 * Filter status (bisa lebih dari satu) memilih ODP yang semua port-nya berstatus salah satu yang dicentang,
 * jadi makin banyak centang makin banyak ODP yang tampil.
 * Sales hanya melihat ODP di stasiun yang dia pilih sebagai stasiun bertugas saat clock-in hari ini.
 */
class OdpMapController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function index(Request $request): View
    {
        $isSales = $request->user()->hasRole(Roles::SALES);
        $dutyStations = $isSales ? $this->dutyStationIds($request->user()) : null;
        $limit = fn (Builder $q, string $column = 'station_id') => $dutyStations === null ? $q : $q->whereIn($column, $dutyStations);

        $stations = $limit(Station::query()->whereHas('odps'), 'id')->orderBy('kota')->orderBy('nama')->get(['id', 'nama', 'kota']);
        $station = $stations->firstWhere('id', $request->integer('station'));
        $statuses = $this->selectedStatuses($request);
        $allStatuses = count($statuses) === count(OdpPort::STATUSES);

        $inScope = fn (Builder $q, string $column = 'station_id') => $station ? $q->where($column, $station->id) : $limit($q, $column);

        $odps = $inScope(Odp::query())
            ->with('station:id,nama')
            // ODP tampil bila semua port-nya berstatus salah satu yang dicentang.
            ->unless($allStatuses, fn ($q) => $q->whereHas('ports')->whereDoesntHave('ports', fn ($p) => $p->whereNotIn('status', $statuses)))
            ->orderBy('kode')
            ->get();

        $portCounts = $this->portCounts($inScope(OdpPort::query()->join('odps', 'odps.id', '=', 'odp_ports.odp_id'), 'odps.station_id'));

        // Angka di kotak status: jumlah ODP di stasiun terpilih yang semua port-nya berstatus itu saja,
        // sama dengan hasil bila hanya kotak itu yang dicentang.
        $statusOdps = $this->statusCounts(array_reduce($portCounts, function (array $sum, array $counts): array {
            $present = array_keys(array_filter($counts));
            if (count($present) === 1) {
                $sum[$present[0]] = ($sum[$present[0]] ?? 0) + 1;
            }

            return $sum;
        }, []));

        $points = $odps
            ->filter(fn (Odp $odp) => $odp->latitude !== null && $odp->longitude !== null)
            ->map(fn (Odp $odp) => [
                'kode' => $odp->kode,
                'odc' => $odp->odc,
                'stasiun' => $odp->station->nama,
                'lokasi' => implode(', ', array_filter([$odp->kelurahan, $odp->kecamatan, $odp->kota])),
                'lat' => $odp->latitude,
                'lng' => $odp->longitude,
                'ports' => $this->statusCounts($portCounts[$odp->id] ?? []),
                'maps' => $odp->mapsUrl(),
            ])
            ->values();

        $portTotals = $this->statusCounts(array_reduce(
            $odps->all(),
            function (array $sum, Odp $odp) use ($portCounts): array {
                foreach ($portCounts[$odp->id] ?? [] as $name => $total) {
                    $sum[$name] = ($sum[$name] ?? 0) + $total;
                }

                return $sum;
            },
            [],
        ));

        return view('odp-maps.index', [
            'isSales' => $isSales,
            'clockedIn' => $dutyStations !== null ? $this->attendance->today($request->user()) !== null : true,
            'stations' => $stations,
            'station' => $station,
            'statuses' => $statuses,
            'allStatuses' => $allStatuses,
            'points' => $points,
            'statusOdps' => $statusOdps,
            'stationOdps' => $inScope(Odp::query())->count(),
            'totals' => [
                'odp' => $odps->count(),
                'located' => $points->count(),
                'unlocated' => $odps->count() - $points->count(),
                'ports' => $portTotals,
                'port' => array_sum($portTotals),
            ],
        ]);
    }

    /**
     * ID stasiun yang dipilih sales sebagai stasiun bertugas saat clock-in hari ini. Kosong bila belum clock-in.
     *
     * @return list<int>
     */
    private function dutyStationIds(User $user): array
    {
        $today = $this->attendance->today($user);
        $names = collect(explode(',', (string) ($today?->stasiun_in ?: $today?->stasiun)))
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->all();

        return $names === [] ? [] : Station::query()->whereIn('nama', $names)->pluck('id')->all();
    }

    /**
     * Status yang dicentang. Tanpa parameter berarti semua; form yang dikirim tanpa centang berarti tidak ada.
     *
     * @return list<string>
     */
    private function selectedStatuses(Request $request): array
    {
        if (! $request->has('status') && ! $request->boolean('f')) {
            return OdpPort::STATUSES;
        }

        return array_values(array_intersect(OdpPort::STATUSES, (array) $request->query('status', [])));
    }

    /**
     * Jumlah port per status untuk setiap ODP, dalam satu query.
     *
     * @return array<int, array<string, int>>
     */
    private function portCounts(Builder $query): array
    {
        $counts = [];
        $query->selectRaw('odp_ports.odp_id, odp_ports.status, COUNT(*) as total')
            ->groupBy('odp_ports.odp_id', 'odp_ports.status')
            ->get()
            ->each(function ($row) use (&$counts): void {
                $counts[$row->odp_id][$row->status] = (int) $row->total;
            });

        return $counts;
    }

    /**
     * Semua status selalu ada, berurutan sesuai OdpPort::STATUSES.
     *
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private function statusCounts(array $counts): array
    {
        $ordered = [];
        foreach (OdpPort::STATUSES as $name) {
            $ordered[$name] = (int) ($counts[$name] ?? 0);
        }

        return $ordered;
    }
}
