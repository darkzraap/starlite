<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\User;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;

/**
 * Angka di menu sidebar dan bar bawah HP, untuk hari ini (WIB) dan sesuai cakupan viewer
 * (PIC hanya sales di bawahnya). Hitungannya sama dengan isi halaman masing-masing.
 */
final class NavCounts
{
    public function __construct(private LeaveService $leaves) {}

    /**
     * Nama route => angka. Route yang tidak boleh dibuka viewer tidak ikut dihitung.
     *
     * @return array<string, int>
     */
    public function for(User $viewer): array
    {
        $counts = [];

        if ($viewer->can('dashboard.view')) {
            $usernames = SalesScope::for($viewer)->mapWithKeys(fn (User $s) => [strtolower($s->username) => true]);
            $present = Attendance::query()
                ->whereDate('tanggal', CarbonImmutable::now('Asia/Jakarta')->toDateString())
                ->pluck('username')
                ->map(fn (string $username) => strtolower($username))
                ->filter(fn (string $username) => $usernames->has($username))
                ->unique()
                ->count();

            $counts['attendance.index'] = $present;
            $counts['attendance.missing'] = $usernames->count() - $present;
        }

        if ($viewer->canAny(['izin.approve', 'izin.view-all'])) {
            $counts['izin.index'] = $this->leaves->visibleTo($viewer, 'Pending')->count();
        }

        return $counts;
    }
}
