<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use App\Support\GajiCalculator;
use App\Support\Roles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Hitungan gaji bulanan semua sales, dipakai halaman Hitung Gaji dan Statistik PIC. */
class GajiService
{
    /**
     * Satu baris per sales (urut nama): hasil GajiCalculator ditambah 'user' dan 'join_source' (akun / clockin / kosong).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function results(int $year, int $month): Collection
    {
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = date('Y-m-t', strtotime($start));

        $sales = User::query()->whereHas('roles', fn ($q) => $q->where('name', Roles::SALES))->orderBy('name')->get();
        $dailyByUser = $this->dailyHc($start, $end);
        $firstClockIn = Attendance::query()
            ->select(DB::raw('LOWER(username) as u'), DB::raw('MIN(tanggal) as first_date'))
            ->groupBy(DB::raw('LOWER(username)'))->pluck('first_date', 'u')
            ->map(fn ($d) => substr((string) $d, 0, 10));

        return $sales->map(function (User $s) use ($dailyByUser, $firstClockIn, $year, $month) {
            $key = strtolower($s->username);
            $fromAccount = $s->tanggal_masuk?->toDateString();
            $join = $fromAccount ?: ($firstClockIn[$key] ?? null);

            return [
                'user' => $s,
                'join_source' => $fromAccount ? 'akun' : ($join ? 'clockin' : 'kosong'),
                ...GajiCalculator::calculate($dailyByUser[$key] ?? [], $join, $year, $month),
            ];
        });
    }

    /**
     * HC dan jam per tanggal untuk tiap sales (kunci username huruf kecil).
     *
     * @return array<string, array<string, array{hc: int, jam_in: ?string, jam_out: ?string}>>
     */
    private function dailyHc(string $start, string $end): array
    {
        $out = [];
        Attendance::query()->whereDate('tanggal', '>=', $start)->whereDate('tanggal', '<=', $end)
            ->orderBy('jam_in')->get(['username', 'tanggal', 'aktual_hc', 'jam_in', 'jam_out'])
            ->each(function (Attendance $a) use (&$out) {
                $date = $a->tanggal->toDateString();
                $row = &$out[strtolower($a->username)][$date];
                $row ??= ['hc' => 0, 'jam_in' => $a->jam_in, 'jam_out' => null];
                $row['hc'] += (int) $a->aktual_hc;
                $row['jam_out'] = $a->jam_out ?: $row['jam_out'];
            });

        return $out;
    }
}
