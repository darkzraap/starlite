<?php

namespace App\Support;

/**
 * Hitung gaji sales per bulan berdasarkan Aktual HC, dipindahkan dari hitungGajiSales di GajiScript.html.
 *
 * Target penuh 60 HC per bulan (2 HC per hari aktif untuk yang masuk tengah bulan). Capai target: 60 HC dihargai
 * Rp 4.000.000 (Rp 66.667/HC) ditambah tier untuk kelebihan di atas 60. Tidak capai: semua HC Rp 50.000, tanpa tier.
 */
final class GajiCalculator
{
    public const HC_PER_HARI = 2;

    public const TARGET_PENUH = 60;

    public const GAJI_TARGET_PENUH = 4_000_000;

    public const HARGA_TIDAK_CAPAI = 50_000;

    public const TIERS = [
        ['tier' => 1, 'min' => 61, 'max' => 90, 'fee' => 50_000, 'reward' => 0],
        ['tier' => 2, 'min' => 91, 'max' => 120, 'fee' => 75_000, 'reward' => 0],
        ['tier' => 3, 'min' => 121, 'max' => PHP_INT_MAX, 'fee' => 75_000, 'reward' => 3_000_000],
    ];

    public const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public static function hargaPerHc(): float
    {
        return self::GAJI_TARGET_PENUH / self::TARGET_PENUH;
    }

    public static function rupiah(int|float $n): string
    {
        return 'Rp '.number_format(round($n), 0, ',', '.');
    }

    /**
     * @param  array<string, array{hc: int, jam_in: ?string, jam_out: ?string}>  $daily  kunci tanggal Y-m-d
     * @param  string|null  $joinDate  tanggal masuk Y-m-d (akun, atau clock-in pertama bila kosong)
     * @return array<string, mixed>
     */
    public static function calculate(array $daily, ?string $joinDate, int $year, int $month): array
    {
        $ym = sprintf('%04d-%02d', $year, $month);
        $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $monthStart = "{$ym}-01";
        $monthEnd = sprintf('%s-%02d', $ym, $daysInMonth);

        $daily = array_filter($daily, fn ($_, $date) => str_starts_with($date, $ym), ARRAY_FILTER_USE_BOTH);
        ksort($daily);
        $totalHc = array_sum(array_column($daily, 'hc'));

        $r = [
            'join_date' => $joinDate ?: null,
            'days_in_month' => $daysInMonth,
            'daily' => $daily,
            'total_hc' => $totalHc,
            'hari_hadir' => count($daily),
            'is_full' => true,
            'hari_aktif' => $daysInMonth,
            'target' => self::TARGET_PENUH,
            'belum_bergabung' => false,
            'capai' => false,
            'hc_dasar' => 0, 'harga_dasar' => 0, 'gaji_dasar' => 0,
            'hc_lebih' => 0, 'tier' => 0, 'fee_tier' => 0, 'gaji_tier' => 0, 'reward' => 0,
            'total' => 0,
        ];

        if ($joinDate && $joinDate > $monthEnd) {
            return [...$r, 'belum_bergabung' => true, 'target' => 0, 'hari_aktif' => 0];
        }

        if ($joinDate && $joinDate > $monthStart) {
            $joinDay = (int) substr($joinDate, 8, 2);
            $r['is_full'] = false;
            $r['hari_aktif'] = $daysInMonth - $joinDay + 1;
            $r['target'] = min(self::TARGET_PENUH, $r['hari_aktif'] * self::HC_PER_HARI);
        }

        $r['capai'] = $r['target'] > 0 && $totalHc >= $r['target'];

        if ($r['capai']) {
            $r['hc_dasar'] = min($totalHc, self::TARGET_PENUH);
            $r['harga_dasar'] = self::hargaPerHc();
            $r['gaji_dasar'] = (int) round($r['hc_dasar'] * self::hargaPerHc());

            foreach (self::TIERS as $t) {
                if ($totalHc >= $t['min'] && $totalHc <= $t['max']) {
                    $r['tier'] = $t['tier'];
                    $r['hc_lebih'] = $totalHc - self::TARGET_PENUH;
                    $r['fee_tier'] = $t['fee'];
                    $r['gaji_tier'] = $r['hc_lebih'] * $t['fee'];
                    $r['reward'] = $t['reward'];
                }
            }
        } else {
            $r['hc_dasar'] = $totalHc;
            $r['harga_dasar'] = self::HARGA_TIDAK_CAPAI;
            $r['gaji_dasar'] = $totalHc * self::HARGA_TIDAK_CAPAI;
        }

        $r['total'] = $r['gaji_dasar'] + $r['gaji_tier'];

        return $r;
    }
}
