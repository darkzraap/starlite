<?php

namespace App\Http\Controllers;

use App\Http\Requests\StationRequest;
use App\Models\Odp;
use App\Models\Station;
use App\Models\User;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StationController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        $stations = Station::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('nama', 'like', "%{$search}%")
                ->orWhere('kota', 'like', "%{$search}%")))
            ->tap(fn ($q) => ColumnFilter::query($q, ['nama' => 'nama', 'kota' => 'kota', 'id' => 'legacy_id']))
            ->orderBy('kota')->orderBy('nama')
            ->paginate(Pagination::PER_PAGE)
            ->withQueryString();

        $salesPerStation = User::query()
            ->selectRaw('stasiun, COUNT(*) as total')
            ->whereNotNull('stasiun')
            ->groupBy('stasiun')
            ->pluck('total', 'stasiun');

        return view('stations.index', compact('stations', 'search', 'salesPerStation'));
    }

    public function create(): View
    {
        return view('stations.form', ['station' => new Station]);
    }

    public function store(StationRequest $request): RedirectResponse
    {
        $station = new Station($request->validated());
        $station->legacy_id = 'STN-'.now('Asia/Jakarta')->format('ymdHis');
        $station->save();

        return redirect()->route('stations.index')->with('status', "Stasiun {$station->nama} ditambahkan.");
    }

    public function edit(Station $station): View
    {
        return view('stations.form', compact('station'));
    }

    public function update(StationRequest $request, Station $station): RedirectResponse
    {
        $station->update($request->validated());

        return redirect()->route('stations.index')->with('status', "Stasiun {$station->nama} diperbarui.");
    }

    public function destroy(Station $station): RedirectResponse
    {
        $odps = Odp::query()->where('station_id', $station->id)->count();
        if ($odps > 0) {
            return redirect()->route('stations.index')->with('error', "Stasiun {$station->nama} masih punya {$odps} ODP. Hapus dulu data ODP-nya di menu ODP Track.");
        }

        $station->delete();

        return redirect()->route('stations.index')->with('status', "Stasiun {$station->nama} dihapus.");
    }
}
