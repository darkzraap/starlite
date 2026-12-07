<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Statistik kehadiran per PIC pada satu tanggal, plus HC dan gaji bulan berjalan (renderPicDashboardStats di AdminScript.html). */
class PicStatsService
{
    public function __construct(private GajiService $gaji) {}

    /** @return Collection<int, array<string, mixed>> */
    public function forDate(CarbonImmutable $date): Collection
    {
        $salaries = $this->gaji->results($date->year, $date->month)->keyBy(fn ($r) => strtolower($r['user']->username));
        $attendance = Attendance::query()->whereDate('tanggal', $date->toDateString())->get()
            ->keyBy(fn (Attendance $a) => strtolower($a->username));
        $onLeave = LeaveRequest::query()->where('status', 'Approved')->get()
            ->filter(fn (LeaveRequest $l) => in_array($date->toDateString(), $l->tanggal_izin ?? [], true))
            ->map(fn (LeaveRequest $l) => strtolower($l->username))->unique()->flip();

        $groups = [];
        foreach ($salaries as $key => $r) {
            /** @var User $s */
            $s = $r['user'];
            $pic = ($p = trim((string) $s->pic)) !== '' && $p !== '-' ? $p : 'Tanpa PIC';
            $g = &$groups[$pic];
            $g ??= ['pic' => $pic, 'total' => 0, 'hadir' => 0, 'tepat' => 0, 'telat' => 0, 'pulang' => 0, 'izin' => 0, 'hc_hari' => 0, 'hc_bulan' => 0, 'gaji' => 0, 'members' => []];

            $a = $attendance->get($key);
            $g['total']++;
            $g['izin'] += $onLeave->has($key) ? 1 : 0;
            if ($a) {
                $g['hadir']++;
                $g['tepat'] += $a->status_in === 'On Time' ? 1 : 0;
                $g['telat'] += $a->status_in === 'Late' ? 1 : 0;
                $g['pulang'] += $a->jam_out ? 1 : 0;
            }
            $hcToday = (int) ($a?->aktual_hc ?? 0);
            $g['hc_hari'] += $hcToday;
            $g['hc_bulan'] += $r['total_hc'];
            $g['gaji'] += $r['total'];
            $g['members'][] = ['nama' => $s->name, 'hc_hari' => $hcToday, 'hc_bulan' => $r['total_hc'], 'target' => $r['target'], 'capai' => $r['capai'], 'tier' => $r['tier'], 'total' => $r['total'], 'belum_bergabung' => $r['belum_bergabung']];
            unset($g);
        }

        return collect($groups)->map(function (array $g) {
            $g['belum'] = max(0, $g['total'] - $g['hadir'] - $g['izin']);
            $g['rate'] = $g['total'] ? (int) round($g['hadir'] / $g['total'] * 100) : 0;
            $g['members'] = collect($g['members'])->sortBy([['hc_bulan', 'desc'], ['nama', 'asc']])->values()->all();

            return $g;
        })->sortBy(fn ($g) => [$g['pic'] === 'Tanpa PIC' ? 1 : 0, strtolower($g['pic'])])->values();
    }
}
