<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Tidak ada halaman ringkasan: akun diarahkan ke halaman pertama yang boleh dibukanya. */
class HomeController extends Controller
{
    /** Urutan pilihan halaman awal: permission => route. */
    private const LANDING = [
        'dashboard.view' => 'attendance.index',
        'izin.approve' => 'izin.index',
        'izin.view-all' => 'izin.index',
        'attendance.manual' => 'manual.index',
        'gaji.view' => 'gaji.index',
        'users.manage' => 'users.index',
        'stations.manage' => 'stations.index',
        'settings.manage' => 'settings.edit',
        'data.import' => 'import.index',
        'access.manage' => 'access.index',
    ];

    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasRole(Roles::SALES)) {
            return redirect()->route('clock.show');
        }
        if ($user->hasRole(Roles::ODP_VIEW)) {
            return redirect()->route('odp-maps.index');
        }
        foreach (self::LANDING as $permission => $route) {
            if ($user->can($permission)) {
                return redirect()->route($route);
            }
        }

        abort(403, 'Akun ini belum punya hak akses. Hubungi Admin.');
    }
}
