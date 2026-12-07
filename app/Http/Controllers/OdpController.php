<?php

namespace App\Http\Controllers;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use App\Support\ColumnFilter;
use App\Support\OdpTemplate;
use App\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** Database ODP Track per stasiun: satu baris per port, diisi lewat impor Excel di halaman stasiunnya. */
class OdpController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        $ports = OdpPort::query()->join('odps', 'odps.id', '=', 'odp_ports.odp_id')
            ->selectRaw('odps.station_id, odp_ports.status, COUNT(*) as total')
            ->groupBy('odps.station_id', 'odp_ports.status')
            ->get()
            ->groupBy('station_id')
            ->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn ($n) => (int) $n));

        $stations = Station::query()
            ->withCount('odps')
            ->withCount(['odps as located_count' => fn ($q) => $q->whereNotNull('latitude')->whereNotNull('longitude')])
            ->addSelect(['odc_count' => Odp::query()->selectRaw('COUNT(DISTINCT odc)')->whereColumn('station_id', 'stations.id')])
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $w->where('nama', 'like', $like)->orWhere('kota', 'like', $like);
            }))
            ->tap(fn ($q) => ColumnFilter::query($q, ['stasiun' => 'nama', 'kota' => 'kota']))
            ->orderByDesc('odps_count')->orderBy('kota')->orderBy('nama')
            ->paginate(Pagination::PER_PAGE)
            ->withQueryString();

        return view('odp.index', [
            'stations' => $stations,
            'ports' => $ports,
            'search' => $search,
            'totals' => [
                'stations' => Odp::query()->distinct()->count('station_id'),
                'all_stations' => Station::query()->count(),
                'odc' => Odp::query()->distinct()->count('odc'),
                'odp' => Odp::query()->count(),
                'located' => Odp::query()->whereNotNull('latitude')->whereNotNull('longitude')->count(),
                'port' => OdpPort::query()->count(),
                'status' => OdpPort::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n),
            ],
        ]);
    }

    public function show(Request $request, Station $station): View
    {
        $search = trim((string) $request->query('q'));
        $status = in_array($request->query('status'), OdpPort::STATUSES, true) ? $request->query('status') : null;

        $query = OdpPort::query()
            ->join('odps', 'odps.id', '=', 'odp_ports.odp_id')
            ->where('odps.station_id', $station->id)
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                foreach (['odps.kode', 'odps.odc', 'odps.kecamatan', 'odps.kelurahan', 'odp_ports.id_pelanggan', 'odp_ports.sn_ont'] as $column) {
                    $w->orWhere($column, 'like', $like);
                }
            }))
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'kode' => 'odps.kode', 'odc' => 'odps.odc', 'port' => 'odp_ports.port', 'status_port' => 'odp_ports.status',
                'id_pelanggan' => 'odp_ports.id_pelanggan', 'sn_ont' => 'odp_ports.sn_ont', 'remark' => 'odp_ports.remark',
                'status_odp' => 'odps.status', 'kota' => 'odps.kota', 'kecamatan' => 'odps.kecamatan', 'kelurahan' => 'odps.kelurahan',
                'latitude' => 'odps.latitude', 'longitude' => 'odps.longitude', 'keterangan' => 'odps.keterangan', 'link_maps' => 'odps.link_maps',
            ]));

        $counts = (clone $query)->selectRaw('odp_ports.status, COUNT(*) as total')->groupBy('odp_ports.status')->pluck('total', 'status');

        $rows = $query
            ->when($status, fn ($q) => $q->where('odp_ports.status', $status))
            ->orderBy('odps.odc')->orderBy('odps.kode')->orderBy('odp_ports.port')
            ->select('odp_ports.*')
            ->with('odp')
            ->paginate(Pagination::PER_PAGE)
            ->withQueryString();

        return view('odp.show', [
            'station' => $station,
            'rows' => $rows,
            'search' => $search,
            'status' => $status,
            'counts' => $counts,
            'totals' => [
                'odc' => $station->odps()->distinct()->count('odc'),
                'odp' => $station->odps()->count(),
            ],
        ]);
    }

    /** Template Excel stasiun ini, sudah berisi port yang tersimpan dan baris kosong untuk diisi. */
    public function template(Station $station): BinaryFileResponse
    {
        return $this->excel($station, export: false);
    }

    /** Template semua stasiun dalam satu ZIP. Tiap file tetap terkunci ke stasiunnya sendiri. */
    public function templates(): BinaryFileResponse|RedirectResponse
    {
        $stations = Station::query()->orderBy('kota')->orderBy('nama')->get();
        if ($stations->isEmpty()) {
            return redirect()->route('odp.index')->with('error', 'Belum ada stasiun untuk dibuatkan template.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'odpzip');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);

        $parts = [];
        $names = [];
        foreach ($stations as $station) {
            $part = tempnam(sys_get_temp_dir(), 'odp');
            (new OdpTemplate)->save($station, $part);
            $parts[] = $part;

            // Nama berbeda bisa jadi slug yang sama (mis. "Stasiun A" dan "Stasiun-A"), jadi yang kedua diberi ID stasiun.
            $name = OdpTemplate::filename($station);
            if (isset($names[$name])) {
                $name = str_replace('.xlsx', "-{$station->id}.xlsx", $name);
            }
            $names[$name] = true;
            $zip->addFile($part, $name);
        }
        $zip->close();

        foreach ($parts as $part) {
            @unlink($part);
        }

        $filename = 'template-odp-semua-stasiun-'.CarbonImmutable::now('Asia/Jakarta')->format('Ymd-Hi').'.zip';

        return response()->download($zipPath, $filename, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** Data port stasiun ini apa adanya. Formatnya sama dengan template, jadi bisa diimpor ulang. */
    public function export(Station $station): BinaryFileResponse
    {
        return $this->excel($station, export: true);
    }

    /** Menghapus semua ODP stasiun ini beserta port-nya. */
    public function destroyAll(Station $station): RedirectResponse
    {
        $ports = OdpPort::query()->whereHas('odp', fn ($q) => $q->where('station_id', $station->id))->count();
        $odps = DB::transaction(fn () => $station->odps()->delete());

        return redirect()->route('odp.show', $station)
            ->with('status', "{$odps} ODP dan {$ports} port di {$station->nama} dihapus.");
    }

    private function excel(Station $station, bool $export): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'odp');
        (new OdpTemplate)->save($station, $path, $export ? 0 : OdpTemplate::BLANK_ROWS);

        return response()->download($path, OdpTemplate::filename($station, $export), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
