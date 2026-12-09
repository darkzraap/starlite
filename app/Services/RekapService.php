<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\LeaveRequest;
use App\Models\OdpHouse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Akumulasi kehadiran dan capaian per sales dalam satu rentang tanggal,
 * dipindahkan dari recalculateSummaryByDateRange di AdminScript.html.
 */
class RekapService
{
    /**
     * @param  Collection<int, User>  $sales
     * @return array{rows: Collection<int, array<string, mixed>>, days: int}
     */
    public function summarize(Collection $sales, ?string $from, ?string $to): array
    {
        $usernames = $sales->map(fn (User $s) => strtolower($s->username))->all();

        // Hanya absensi sales yang diminta, supaya ringkasan satu sales tidak membaca seluruh riwayat.
        $logs = Attendance::query()
            ->with('odpVisits.houses')
            ->whereIn(DB::raw('LOWER(username)'), $usernames ?: [''])
            ->when($from, fn ($q) => $q->whereDate('tanggal', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('tanggal', '<=', $to))
            ->get()
            ->filter(fn (Attendance $a) => in_array(strtolower($a->username), $usernames, true))
            ->groupBy(fn (Attendance $a) => strtolower($a->username));

        $km = GpsTrack::query()->whereIn('attendance_legacy_id', $logs->flatten()->pluck('legacy_id'))
            ->pluck('total_jarak_km', 'attendance_legacy_id');

        // Tanpa rentang: pembagi hari adalah jumlah tanggal berbeda yang punya absensi.
        $days = ($from && $to)
            ? max(1, (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1)
            : max(1, $logs->flatten()->map(fn (Attendance $a) => $a->tanggal->toDateString())->unique()->count());

        $leaves = LeaveRequest::query()->whereIn('status', ['Approved', 'Pending'])->get()
            ->groupBy(fn (LeaveRequest $l) => strtolower($l->username));
        $knownDates = ($from || $to) ? null : $logs->flatten()->map(fn (Attendance $a) => $a->tanggal->toDateString())->unique()->all();

        $rows = $sales->map(function (User $s) use ($logs, $km, $leaves, $from, $to, $days, $knownDates) {
            $key = strtolower($s->username);
            $mine = $logs->get($key, collect());
            $attendedDates = $mine->map(fn (Attendance $a) => $a->tanggal->toDateString())->unique();

            $izin = ['Approved' => [], 'Pending' => []];
            foreach ($leaves->get($key, collect()) as $l) {
                foreach ($l->tanggal_izin ?? [] as $d) {
                    if (($from && $d < $from) || ($to && $d > $to)) {
                        continue;
                    }
                    if ($knownDates !== null && ! in_array($d, $knownDates, true)) {
                        continue;
                    }
                    if ($attendedDates->contains($d)) {
                        continue;
                    }
                    $izin[$l->status][$d] = true;
                }
            }

            $hadir = $mine->count();
            $totalKm = (float) $mine->sum(fn (Attendance $a) => (float) ($km[$a->legacy_id] ?? 0));
            $izinDays = count($izin['Approved']);

            return [
                'user' => $s,
                'hadir' => $hadir,
                'tepat' => $mine->filter(fn ($a) => $a->status_in === 'On Time')->count(),
                'telat' => $mine->filter(fn ($a) => $a->status_in === 'Late')->count(),
                'belum_out' => $mine->filter(fn ($a) => ! $a->jam_out)->count(),
                'lengkap' => $mine->filter(fn ($a) => (bool) $a->jam_out)->count(),
                'susulan' => $mine->filter(fn (Attendance $a) => $a->isLateOut())->count(),
                'izin' => $izinDays,
                'izin_pending' => count($izin['Pending']),
                'belum_in' => max(0, $days - $attendedDates->count() - $izinDays),
                'target_visit' => (int) $mine->sum('target_visit'),
                'target_hc' => (int) $mine->sum('target_closing_hc'),
                'rumah' => $mine->sum(fn (Attendance $a) => $a->odpHouses()->count()),
                'wo' => (int) $mine->sum('aktual_wo'),
                'hc' => (int) $mine->sum('aktual_hc'),
                'ditolak' => (int) $mine->sum('aktual_ditolak'),
                'prospek' => $mine->sum(fn (Attendance $a) => $a->odpHouses()->where('tolak', OdpHouse::PROSPEK)->count()),
                'odp_plan' => $mine->sum(fn (Attendance $a) => $a->odpPlan()->count()),
                'odp_aktual' => $mine->sum(fn (Attendance $a) => $a->odpDone()->count()),
                'km' => $totalKm,
                'km_avg' => $hadir ? $totalKm / $hadir : 0,
            ];
        })->values();

        return ['rows' => $rows, 'days' => $days];
    }
}
