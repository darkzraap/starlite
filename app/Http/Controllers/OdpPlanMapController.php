<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\User;
use App\Support\SalesScope;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Peta perbandingan ODP plan dan aktual pada satu tanggal, dari riwayat absensi.
 * Tiap kunjungan ODP jadi satu titik di koordinat ODP yang disalin saat dipilih:
 * plan dikunjungi, tambahan dikunjungi, belum/tidak dikunjungi, atau plan yang dihapus sales.
 * Rumah yang dicatat sales tampil di posisi GPS saat dicatat (Rumah 1, 2, ... per ODP).
 */
class OdpPlanMapController extends Controller
{
    /** Kategori titik => label, urutan legenda. */
    public const CATEGORIES = [
        'visited' => 'Plan dikunjungi',
        'extra' => 'Tambahan dikunjungi',
        'missed' => 'Belum / tidak dikunjungi',
        'removed' => 'Plan dihapus sales',
    ];

    public function __invoke(Request $request): View
    {
        $date = $this->date($request);
        $usernames = SalesScope::for($request->user())->map(fn (User $s) => strtolower($s->username))->all();

        $records = Attendance::query()
            ->with(['odpVisits.odp:id,latitude,longitude', 'odpVisits.houses'])
            ->whereDate('tanggal', $date->toDateString())
            ->whereHas('odpVisits')
            ->orderBy('nama_sales')
            ->get()
            ->filter(fn (Attendance $a) => in_array(strtolower($a->username), $usernames, true))
            ->values();

        $points = collect();
        $houses = collect();
        $sales = $records->map(function (Attendance $a) use ($points, $houses) {
            $tz = Timezone::forProvinsi($a->provinsi);
            $counts = array_fill_keys(array_keys(self::CATEGORIES), 0);
            $unlocated = 0;
            $houseCount = 0;
            $housesUnlocated = 0;

            foreach ($a->odpVisits as $v) {
                foreach ($v->houses->values() as $i => $h) {
                    $houseCount++;
                    if ($h->lat === null || $h->lng === null) {
                        $housesUnlocated++;

                        continue;
                    }
                    $houses->push([
                        'sales' => $a->id,
                        'nama' => $a->nama_sales,
                        'no' => $i + 1,
                        'kode' => $v->kode,
                        'hasil' => $h->hasil,
                        'tolak' => $h->tolak,
                        'detail' => $h->detail(),
                        'catatan' => $h->catatan,
                        'lat' => $h->lat,
                        'lng' => $h->lng,
                        // Ujung garis dari ODP ke rumah ini.
                        'odp_lat' => $v->odp_lat ?? $v->odp?->latitude,
                        'odp_lng' => $v->odp_lng ?? $v->odp?->longitude,
                        'jam' => $h->created_at?->timezone($tz['tz'])->format('H:i').' '.$tz['label'],
                        'jarak' => $h->jarak_m,
                        'akurasi' => $h->akurasi_m,
                    ]);
                }
                $category = $this->category($v);
                $counts[$category]++;
                // Titik dari salinan saat dipilih; ODP lama tanpa salinan memakai koordinat ODP Track bila masih ada.
                $lat = $v->odp_lat ?? $v->odp?->latitude;
                $lng = $v->odp_lng ?? $v->odp?->longitude;
                if ($lat === null || $lng === null) {
                    $unlocated++;

                    continue;
                }
                $points->push([
                    'sales' => $a->id,
                    'nama' => $a->nama_sales,
                    'kode' => $v->kode,
                    'stasiun' => $v->stasiun,
                    'cat' => $category,
                    'jenis' => $v->planned ? 'Plan' : 'Tambahan',
                    'status' => $v->statusLabel((bool) $a->jam_out),
                    'lat' => $lat,
                    'lng' => $lng,
                    'evidence' => $v->hasEvidence() && ! $v->manual ? $v->evidence_at->timezone($tz['tz'])->format('H:i').' '.$tz['label'] : null,
                    'manual' => $v->hasEvidence() && $v->manual,
                    'jarak' => $v->jarak_m,
                    'ev_lat' => $v->lat,
                    'ev_lng' => $v->lng,
                    'foto' => $v->foto ? route('attendance.odp-photo', $v) : null,
                ]);
            }

            return [
                'id' => $a->id,
                'nama' => $a->nama_sales,
                'username' => $a->username,
                'stasiun' => $a->stasiun_in ?: $a->stasiun,
                'plan' => $a->odpPlan()->count(),
                'counts' => $counts,
                'unlocated' => $unlocated,
                'rumah' => $houseCount,
                'rumah_tanpa_lokasi' => $housesUnlocated,
                'skip' => $a->odp_skip_reason,
            ];
        });

        $selected = $sales->first(fn (array $s) => strcasecmp($s['username'], (string) $request->query('sales')) === 0);
        $total = fn (string $key) => $sales->sum(fn (array $s) => $s['counts'][$key]);

        return view('attendance.odp-map', [
            'date' => $date,
            'sales' => $sales,
            'points' => $points->values(),
            'houses' => $houses->values(),
            'selected' => $selected['id'] ?? null,
            'categories' => self::CATEGORIES,
            'stats' => [
                'plan' => $sales->sum('plan'),
                'visited' => $total('visited'),
                'extra' => $total('extra'),
                'missed' => $total('missed'),
                'unlocated' => $sales->sum('unlocated'),
                'rumah' => $sales->sum('rumah'),
                'rumah_tanpa_lokasi' => $sales->sum('rumah_tanpa_lokasi'),
            ],
            'scoped' => SalesScope::isLimited($request->user()),
        ]);
    }

    private function category(AttendanceOdp $visit): string
    {
        return match (true) {
            ! $visit->isActive() => 'removed',
            ! $visit->hasEvidence() => 'missed',
            $visit->planned => 'visited',
            default => 'extra',
        };
    }

    private function date(Request $request): CarbonImmutable
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        try {
            $date = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('date'), 'Asia/Jakarta') : $today;
        } catch (\Throwable) {
            $date = $today;
        }

        return $date ?: $today;
    }
}
