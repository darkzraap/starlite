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

        return view('clock.show', $this->leaves->dashboard($user) + [
            'user' => $user,
            'zone' => $zone,
            'now' => $now,
            'today' => $today = $this->attendance->today($user),
            'track' => $today ? GpsTrack::query()->where('attendance_legacy_id', $today->legacy_id)->first() : null,
            'maxClockIn' => Setting::value(Setting::MAX_CLOCK_IN),
            'minClockOut' => Setting::value(Setting::MIN_CLOCK_OUT),
            'stations' => Station::query()->orderBy('kota')->orderBy('nama')->get(['kota', 'nama']),
            'history' => Attendance::query()
                ->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
                ->orderByDesc('tanggal')->limit(31)->get(),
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
