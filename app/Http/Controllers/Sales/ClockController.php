<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClockInRequest;
use App\Http\Requests\ClockOutRequest;
use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Setting;
use App\Models\Station;
use App\Services\AttendanceRejected;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\OdpVisitService;
use App\Support\Timezone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClockController extends Controller
{
    public function __construct(private AttendanceService $attendance, private LeaveService $leaves) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $zone = Timezone::forProvinsi($user->provinsi);
        $now = Timezone::nowFor($user->provinsi);

        // Total HC per bulan. Tanpa pilihan (atau pilihan di luar daftar) yang tampil bulan berjalan.
        $byMonth = Attendance::query()
            ->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
            ->get(['tanggal', 'aktual_hc'])
            ->groupBy(fn (Attendance $a) => $a->tanggal->format('Y-m'));
        $months = $byMonth->keys()->push($now->format('Y-m'))->unique()->sortDesc()->values();
        $month = $months->contains($request->query('bulan')) ? $request->query('bulan') : $now->format('Y-m');
        $monthRows = $byMonth->get($month, collect());

        $today = $this->attendance->today($user)?->load('odpVisits.odp:id,latitude,longitude');
        $odpMissing = collect();
        if ($today && ! $today->jam_out) {
            $odpMissing = $today->odpActive()->reject->hasEvidence()->pluck('kode');
            if ($today->odpActive()->isEmpty() && $today->odpPlan()->isNotEmpty()) {
                $odpMissing = collect(['minimal 1 ODP']);
            }
        }

        return view('clock.show', $this->leaves->dashboard($user) + [
            'months' => $months,
            'month' => $month,
            'monthHc' => (int) $monthRows->sum('aktual_hc'),
            'monthDays' => $monthRows->count(),
            'user' => $user,
            'zone' => $zone,
            'now' => $now,
            'today' => $today,
            'odpMissing' => $odpMissing,
            'radius' => OdpVisitService::radius(),
            'track' => $today ? GpsTrack::query()->where('attendance_legacy_id', $today->legacy_id)->first() : null,
            'maxClockIn' => Setting::value(Setting::MAX_CLOCK_IN),
            'minClockOut' => Setting::value(Setting::MIN_CLOCK_OUT),
            'stations' => Station::query()->orderBy('kota')->orderBy('nama')->get(['kota', 'nama']),
            'history' => Attendance::query()
                ->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
                ->with('odpVisits')->orderByDesc('tanggal')->limit(31)->get(),
        ]);
    }

    public function clockIn(ClockInRequest $request): RedirectResponse
    {
        try {
            $record = $this->attendance->clockIn($request->user(), $request->safe()->except('foto'), $request->file('foto'));
        } catch (AttendanceRejected $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $label = Timezone::forProvinsi($request->user()->provinsi)['label'];
        $status = $record->status_in === 'Late' ? 'terlambat' : 'tepat waktu';

        return redirect()->route('clock.show')->with('status', 'Clock-in tercatat pukul '.substr($record->jam_in, 0, 5)." {$label}, {$status}.");
    }

    public function clockOut(ClockOutRequest $request): RedirectResponse
    {
        try {
            $record = $this->attendance->clockOut($request->user(), $request->safe()->except('foto'), $request->file('foto'));
        } catch (AttendanceRejected $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $label = Timezone::forProvinsi($request->user()->provinsi)['label'];

        return redirect()->route('clock.show')->with('status', 'Clock-out tercatat pukul '.substr($record->jam_out, 0, 5)." {$label}. Kehadiran hari ini lengkap.");
    }
}
