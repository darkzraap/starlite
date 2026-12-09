<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\GpsTrack;
use App\Models\OdpHouse;
use App\Models\User;
use App\Services\RekapService;
use App\Support\SalesScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Isi pop up Detail di Attendance Harian: semua data satu sales pada tanggal itu
 * (kehadiran, capaian, ODP, rumah, prospek), lalu akumulasinya bulan itu dan sejak awal.
 * Dimuat saat tombol Detail ditekan, supaya tabel harian tetap ringan.
 */
class SalesSummaryController extends Controller
{
    public function __invoke(Request $request, Attendance $attendance, RekapService $rekap): View
    {
        $sales = SalesScope::for($request->user())
            ->first(fn (User $s) => strcasecmp($s->username, $attendance->username) === 0);
        abort_if($sales === null, 404);

        $attendance->load('odpVisits.houses');
        $date = $attendance->tanggal->toImmutable();
        // Rumah beserta ODP dan nomornya (Rumah 1, 2, ...), sama dengan yang dilihat sales.
        $houses = $attendance->odpActive()->flatMap(fn (AttendanceOdp $v) => $v->houses->values()
            ->map(fn (OdpHouse $h, int $i) => ['house' => $h, 'kode' => $v->kode, 'no' => $i + 1]));

        return view('attendance._sales-summary', [
            'a' => $attendance,
            'sales' => $sales,
            'km' => $attendance->legacy_id ? GpsTrack::query()->where('attendance_legacy_id', $attendance->legacy_id)->value('total_jarak_km') : null,
            'closings' => $houses->filter(fn (array $e) => in_array($e['house']->hasil, OdpHouse::WITH_CID, true))->values(),
            'prospects' => $houses->filter(fn (array $e) => $e['house']->tolak === OdpHouse::PROSPEK)->values(),
            'refusals' => $houses->filter(fn (array $e) => $e['house']->tolak === OdpHouse::TIDAK_BERMINAT)->values(),
            'month' => $rekap->summarize(collect([$sales]), $date->startOfMonth()->toDateString(), $date->toDateString())['rows']->first(),
            'all' => $rekap->summarize(collect([$sales]), null, $date->toDateString())['rows']->first(),
            'date' => $date,
        ]);
    }
}
