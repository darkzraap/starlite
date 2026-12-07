<?php

namespace Tests\Unit;

use App\Support\GajiCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GajiCalculatorTest extends TestCase
{
    /** Satu hari per entri, HC dibagi rata supaya totalnya sesuai. */
    private function daily(int $totalHc, int $days = 20, string $ym = '2026-12'): array
    {
        $out = [];
        for ($i = 1; $i <= $days; $i++) {
            $out[sprintf('%s-%02d', $ym, $i)] = ['hc' => intdiv($totalHc, $days) + ($i <= $totalHc % $days ? 1 : 0), 'jam_in' => '08:00:00', 'jam_out' => '18:00:00'];
        }

        return $out;
    }

    #[DataProvider('cases')]
    public function test_full_month(int $hc, bool $capai, int $tier, int $total, int $reward): void
    {
        $r = GajiCalculator::calculate($this->daily($hc), null, 2026, 12);

        $this->assertSame($hc, $r['total_hc']);
        $this->assertSame(60, $r['target']);
        $this->assertSame($capai, $r['capai']);
        $this->assertSame($tier, $r['tier']);
        $this->assertSame($total, $r['total']);
        $this->assertSame($reward, $r['reward']);
    }

    public static function cases(): array
    {
        return [
            'tidak capai 50 HC' => [50, false, 0, 2_500_000, 0],
            'tepat target 60 HC' => [60, true, 0, 4_000_000, 0],
            'tier 1 di 61 HC' => [61, true, 1, 4_050_000, 0],
            'tier 1 di 75 HC' => [75, true, 1, 4_750_000, 0],
            'tier 1 batas atas 90 HC' => [90, true, 1, 4_000_000 + 30 * 50_000, 0],
            'tier 2 di 91 HC' => [91, true, 2, 4_000_000 + 31 * 75_000, 0],
            'tier 3 di 121 HC dapat reward barang' => [121, true, 3, 4_000_000 + 61 * 75_000, 3_000_000],
            'tanpa HC sama sekali' => [0, false, 0, 0, 0],
        ];
    }

    public function test_mid_month_join_scales_target_by_active_days(): void
    {
        // Masuk tgl 21 Desember: 11 hari aktif x 2 HC = target 22.
        $r = GajiCalculator::calculate($this->daily(22, 11, '2026-12'), '2026-12-21', 2026, 12);

        $this->assertFalse($r['is_full']);
        $this->assertSame(11, $r['hari_aktif']);
        $this->assertSame(22, $r['target']);
        $this->assertTrue($r['capai']);
        $this->assertSame(1_466_667, $r['gaji_dasar']);
    }

    public function test_target_is_capped_at_sixty_for_early_joiners(): void
    {
        $r = GajiCalculator::calculate([], '2026-12-02', 2026, 12);

        $this->assertSame(60, $r['target']);
        $this->assertFalse($r['capai']);
    }

    public function test_joining_after_the_month_means_no_pay(): void
    {
        $r = GajiCalculator::calculate($this->daily(10), '2027-01-05', 2026, 12);

        $this->assertTrue($r['belum_bergabung']);
        $this->assertSame(0, $r['total']);
        $this->assertSame(0, $r['target']);
    }

    public function test_only_days_of_the_requested_month_count(): void
    {
        $daily = $this->daily(10, 5, '2026-12') + $this->daily(40, 5, '2026-11');
        $r = GajiCalculator::calculate($daily, null, 2026, 12);

        $this->assertSame(10, $r['total_hc']);
        $this->assertSame(5, $r['hari_hadir']);
    }

    public function test_rupiah_format(): void
    {
        $this->assertSame('Rp 4.750.000', GajiCalculator::rupiah(4_750_000));
    }
}
