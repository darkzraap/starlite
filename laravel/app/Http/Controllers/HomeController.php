<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\ImportRun;
use App\Models\LeaveRequest;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Sales langsung ke halaman absen.
        if ($user->hasRole(Roles::SALES)) {
            return redirect()->route('clock.show');
        }
        abort_unless($user->can('dashboard.view'), 403, 'Akun ini belum punya role. Hubungi Admin.');

        $roleCounts = collect(Roles::ALL)->mapWithKeys(fn ($role) => [$role => User::query()->whereHas('roles', fn ($q) => $q->where('name', $role))->count()]);

        return view('home.overview', [
            'roleCounts' => $roleCounts,
            'totals' => [
                'Stasiun' => Station::query()->count(),
                'Absensi' => Attendance::query()->count(),
                'Jejak GPS' => GpsTrack::query()->count(),
                'Izin' => LeaveRequest::query()->count(),
            ],
            'attendanceRange' => Attendance::query()->selectRaw('MIN(tanggal) as first, MAX(tanggal) as last')->first(),
            'pendingIzin' => LeaveRequest::query()->where('status', 'Pending')->count(),
            'lastImport' => $user->can('data.import') ? ImportRun::query()->latest()->first() : null,
        ]);
    }
}
