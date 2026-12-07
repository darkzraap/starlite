<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\User;
use App\Support\Geo;
use App\Support\SalesScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Peta rute semua sales pada satu tanggal (Peta Monitoring di aplikasi lama).
 * PIC hanya melihat sales di bawahnya. Absensi lama tanpa rute terinci memakai titik clock-in dan clock-out.
 */
class GpsMapController extends Controller
{
    public function index(Request $request): View
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        try {
            $date = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('date'), 'Asia/Jakarta') : $today;
        } catch (\Throwable) {
            $date = $today;
        }
        $date = ($date ?: $today)->min($today);

        $sales = SalesScope::for($request->user())->keyBy(fn (User $s) => strtolower($s->username));
        $attendances = Attendance::query()->whereDate('tanggal', $date->toDateString())->get()
            ->filter(fn (Attendance $a) => $sales->has(strtolower($a->username)))->values();
        $tracks = GpsTrack::query()->whereIn('attendance_legacy_id', $attendances->pluck('legacy_id'))->get()->keyBy('attendance_legacy_id');

        $payload = $attendances->map(fn (Attendance $a) => $this->payload($a, $tracks->get($a->legacy_id), $sales[strtolower($a->username)]))
            ->sortBy('nama')->values();

        return view('peta.index', [
            'date' => $date,
            'tracks' => $payload,
            'stats' => [
                'aktif' => $payload->where('status', 'CONNECTED')->count(),
                'terputus' => $payload->where('status', 'DISCONNECTED')->count(),
                'selesai' => $payload->where('status', 'COMPLETED')->count(),
                'km' => round($payload->sum('km'), 2),
            ],
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(Attendance $a, ?GpsTrack $track, User $sales): array
    {
        $points = $track?->waypoints ?: $this->fallbackPoints($a);

        return [
            'id' => $a->legacy_id,
            'username' => $a->username,
            'nama' => $a->nama_sales,
            'pic' => $sales->pic ?: '-',
            'stasiun' => $a->stasiun_in ?: $a->stasiun,
            'status' => $track?->status_koneksi ?: ($a->jam_out ? 'COMPLETED' : 'CONNECTED'),
            'last_sync' => $track?->last_sync?->format('H:i:s'),
            'km' => (float) ($track?->total_jarak_km ?? Geo::routeKm($points)),
            'titik' => $track?->total_titik ?? count($points),
            'detail' => (bool) $track,
            'jam_in' => $a->jam_in ? substr($a->jam_in, 0, 5) : null,
            'jam_out' => $a->jam_out ? substr($a->jam_out, 0, 5) : null,
            'status_in' => $a->status_in,
            'target_visit' => $a->target_visit,
            'wo' => $a->aktual_wo,
            'hc' => $a->aktual_hc,
            'waypoints' => array_values($points),
        ];
    }

    /** Titik clock-in dan clock-out dari kolom koordinat, untuk absensi tanpa rute terinci. */
    private function fallbackPoints(Attendance $a): array
    {
        return collect([['CLOCK_IN', $a->koordinat_in, $a->jam_in, 'Titik clock-in'], ['CLOCK_OUT', $a->koordinat_out, $a->jam_out, 'Titik clock-out']])
            ->map(fn ($p) => ($c = Geo::parse($p[1])) ? ['type' => $p[0], ...$c, 'time' => $p[2] ? substr($p[2], 0, 8) : '', 'acc' => 0, 'note' => $p[3]] : null)
            ->filter()->values()->all();
    }
}
