<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProspectController;
use App\Services\OdpHouseService;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\Timezone;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Riwayat prospek milik sales: semua prospek yang pernah dicatat, dengan status follow up dan tombol untuk mengirim follow up lagi. */
class ProspectHistoryController extends Controller
{
    public function __construct(private OdpHouseService $houses) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q'));
        $followUp = array_key_exists((string) $request->query('fu'), ProspectController::FOLLOW_UPS) ? (string) $request->query('fu') : 'semua';

        $base = $this->houses->prospectsOf($user)->when($search !== '', function ($q) use ($search) {
            $like = ColumnFilter::like($search);
            $q->where(fn ($w) => $w->where('nama', 'like', $like)->orWhere('no_hp', 'like', $like)->orWhere('alamat', 'like', $like));
        });
        $counts = [
            'semua' => (clone $base)->count(),
            'belum' => (clone $base)->whereNull('followed_up_at')->count(),
            'sudah' => (clone $base)->whereNotNull('followed_up_at')->count(),
        ];

        $rows = $base
            ->when($followUp === 'belum', fn ($q) => $q->whereNull('followed_up_at'))
            ->when($followUp === 'sudah', fn ($q) => $q->whereNotNull('followed_up_at'))
            ->with('visit:id,kode')
            // Yang belum di-follow up di atas, jadwal terdekat dulu; yang belum terjadwal paling bawah.
            ->orderByRaw('followed_up_at IS NOT NULL')
            ->orderByRaw('tanggal_kembali IS NULL')
            ->orderBy('tanggal_kembali')
            ->orderByDesc('id')
            ->paginate(Pagination::PER_PAGE)
            ->withQueryString();

        return view('clock.prospects', [
            'rows' => $rows,
            'counts' => $counts,
            'followUp' => $followUp,
            'search' => $search,
            'today' => Timezone::nowFor($user->provinsi)->toDateString(),
            'zone' => Timezone::forProvinsi($user->provinsi),
        ]);
    }
}
