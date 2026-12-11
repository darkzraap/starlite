<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\Admin\ManualAttendanceController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendancePhotoController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\GajiController;
use App\Http\Controllers\GpsMapController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LeaveManagementController;
use App\Http\Controllers\OdpController;
use App\Http\Controllers\OdpHistoryController;
use App\Http\Controllers\OdpMapController;
use App\Http\Controllers\OdpPlanMapController;
use App\Http\Controllers\OdpPortController;
use App\Http\Controllers\PicStatsController;
use App\Http\Controllers\ProspectController;
use App\Http\Controllers\RekapController;
use App\Http\Controllers\Sales\ClockController;
use App\Http\Controllers\Sales\GpsController;
use App\Http\Controllers\Sales\LeaveController;
use App\Http\Controllers\Sales\OdpHouseController;
use App\Http\Controllers\Sales\OdpVisitController;
use App\Http\Controllers\Sales\ProspectHistoryController;
use App\Http\Controllers\SalesOverviewController;
use App\Http\Controllers\SalesSummaryController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', HomeController::class)->name('home');

    // Sales: clock-in dan clock-out
    Route::middleware('role:Sales')->prefix('absen')->name('clock.')->group(function () {
        Route::get('/', [ClockController::class, 'show'])->name('show');
        Route::post('/in', [ClockController::class, 'clockIn'])->name('in');
        Route::post('/out', [ClockController::class, 'clockOut'])->name('out');
        Route::post('/out-susulan', [ClockController::class, 'lateClockOut'])->name('out-late');
        Route::post('/gps', [GpsController::class, 'sync'])->middleware('throttle:90,1')->name('gps');
        Route::get('/odp', [OdpVisitController::class, 'options'])->name('odps');
        Route::post('/odp', [OdpVisitController::class, 'store'])->name('odp.store');
        Route::post('/odp/alasan', [OdpVisitController::class, 'skip'])->name('odp.skip');
        Route::delete('/odp/alasan', [OdpVisitController::class, 'unskip'])->name('odp.unskip');
        Route::post('/odp/{visit}/evidence', [OdpVisitController::class, 'evidence'])->whereNumber('visit')->name('odp.evidence');
        Route::delete('/odp/{visit}', [OdpVisitController::class, 'destroy'])->whereNumber('visit')->name('odp.destroy');
        Route::post('/odp/{visit}/rumah', [OdpHouseController::class, 'store'])->whereNumber('visit')->name('house.store');
        Route::patch('/rumah/{house}', [OdpHouseController::class, 'update'])->whereNumber('house')->name('house.update');
        Route::post('/rumah/{house}/follow-up', [OdpHouseController::class, 'followUp'])->whereNumber('house')->name('house.followup');
        Route::delete('/rumah/{house}', [OdpHouseController::class, 'destroy'])->whereNumber('house')->name('house.destroy');
    });

    // Sales: riwayat prospek rumah
    Route::get('/prospek', ProspectHistoryController::class)->middleware('role:Sales')->name('sales.prospects');

    // Sales: pengajuan izin
    Route::middleware('role:Sales')->prefix('izin')->name('izin.')->group(function () {
        Route::get('/', fn () => redirect()->route('clock.show'))->name('sales');
        Route::post('/', [LeaveController::class, 'store'])->name('store');
        Route::delete('/{leave}', [LeaveController::class, 'cancel'])->name('cancel')->whereNumber('leave');
    });

    // Persetujuan izin (PIC, Admin) dan pantauan (hak Lihat semua izin)
    Route::prefix('izin/kelola')->name('izin.')->group(function () {
        Route::get('/', [LeaveManagementController::class, 'index'])->middleware('permission:izin.approve|izin.view-all')->name('index');
        Route::post('/{leave}', [LeaveManagementController::class, 'decide'])->middleware('permission:izin.approve')->name('decide')->whereNumber('leave');
        Route::delete('/{leave}', [LeaveManagementController::class, 'destroy'])->middleware('permission:izin.manage')->name('destroy')->whereNumber('leave');
    });

    // Pemantauan absensi (Admin, PIC)
    Route::middleware('permission:dashboard.view')->prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/belum', [AttendanceController::class, 'missing'])->name('missing');
        Route::get('/semua', [AttendanceController::class, 'all'])->name('all');
        Route::get('/export', [AttendanceController::class, 'export'])->name('export');
        Route::get('/kunjungan-odp', OdpHistoryController::class)->name('odp-history');
        Route::get('/prospek-rumah', ProspectController::class)->name('prospects');
        Route::get('/ringkasan', SalesOverviewController::class)->name('overview');
        // Isi pop up Detail di Attendance Harian, dimuat saat tombolnya ditekan.
        Route::get('/ringkasan/{attendance}', SalesSummaryController::class)->whereNumber('attendance')->name('summary');
        Route::get('/peta-odp', OdpPlanMapController::class)->name('odp-map');
    });
    Route::get('/peta', [GpsMapController::class, 'index'])->middleware('permission:dashboard.view')->name('peta.index');
    Route::middleware('permission:attendance.manual')->prefix('attendance/manual')->name('manual.')->group(function () {
        Route::get('/', [ManualAttendanceController::class, 'index'])->name('index');
        Route::post('/', [ManualAttendanceController::class, 'store'])->name('store');
    });
    // Terbuka untuk semua akun yang login, termasuk Sales.
    Route::get('/odp-maps', [OdpMapController::class, 'index'])->name('odp-maps.index');
    // ODP Track hanya untuk pemegang izin Impor data (bawaan: Admin). Peta ODP terbuka untuk semua.
    Route::prefix('odp')->name('odp.')->middleware('permission:data.import')->group(function () {
        Route::get('/', [OdpController::class, 'index'])->name('index');
        Route::get('/templates', [OdpController::class, 'templates'])->middleware('permission:data.import')->name('templates');
        Route::delete('/', [OdpController::class, 'destroyEverything'])->middleware('permission:data.import')->name('destroy-everything');
        Route::get('/{station}', [OdpController::class, 'show'])->whereNumber('station')->name('show');
        Route::get('/{station}/template', [OdpController::class, 'template'])->whereNumber('station')
            ->middleware('permission:data.import')->name('template');
        Route::get('/{station}/export', [OdpController::class, 'export'])->whereNumber('station')->name('export');
        Route::delete('/{station}', [OdpController::class, 'destroyAll'])->whereNumber('station')
            ->middleware('permission:data.import')->name('destroy-all');

        Route::middleware('permission:data.import')->whereNumber(['station', 'port'])->group(function () {
            Route::post('/{station}/ports', [OdpPortController::class, 'store'])->name('ports.store');
            Route::patch('/{station}/ports/{port}', [OdpPortController::class, 'update'])->name('ports.update');
            Route::delete('/{station}/ports/{port}', [OdpPortController::class, 'destroy'])->name('ports.destroy');
        });
    });
    Route::get('/rekap', [RekapController::class, 'index'])->middleware('permission:dashboard.view')->name('rekap.index');
    Route::get('/rekap/export', [RekapController::class, 'export'])->middleware('permission:dashboard.view')->name('rekap.export');
    Route::get('/attendance/{attendance}/foto/{type}', AttendancePhotoController::class)
        ->whereIn('type', ['in', 'out'])->name('attendance.photo');
    Route::get('/attendance/odp/{visit}/foto', [AttendancePhotoController::class, 'odp'])->whereNumber('visit')->name('attendance.odp-photo');

    Route::middleware('permission:gaji.view')->prefix('gaji')->name('gaji.')->group(function () {
        Route::get('/', [GajiController::class, 'index'])->name('index');
        Route::get('/export', [GajiController::class, 'export'])->name('export');
        Route::put('/{user}/tanggal-masuk', [GajiController::class, 'updateJoinDate'])->name('join')->whereNumber('user');
    });

    Route::get('/statistik-pic', [PicStatsController::class, 'index'])->middleware('permission:gaji.view')->name('pic-stats.index');

    Route::middleware('permission:users.manage')->group(function () {
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password')->whereNumber('user');
        Route::post('/users/akun-pic', [UserController::class, 'generatePicAccounts'])->name('users.pic-accounts');
        Route::resource('users', UserController::class)->except('show');
    });

    Route::middleware('permission:access.manage')->prefix('hak-akses')->name('access.')->group(function () {
        Route::get('/', [AccessController::class, 'index'])->name('index');
        Route::get('/{user}', [AccessController::class, 'edit'])->name('edit')->whereNumber('user');
        Route::put('/{user}', [AccessController::class, 'update'])->name('update')->whereNumber('user');
    });

    Route::middleware('permission:stations.manage')->group(function () {
        Route::resource('stations', StationController::class)->except('show');
    });

    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
    });

    Route::middleware('permission:data.import')->prefix('import')->name('import.')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::post('/', [ImportController::class, 'upload'])->name('upload');
        Route::get('/template/{target}', [ImportController::class, 'template'])->name('template');
        Route::get('/{token}', [ImportController::class, 'preview'])->name('preview')->whereUuid('token');
        Route::post('/{token}', [ImportController::class, 'commit'])->name('commit')->whereUuid('token');
        Route::delete('/{token}', [ImportController::class, 'cancel'])->name('cancel')->whereUuid('token');
    });
});
