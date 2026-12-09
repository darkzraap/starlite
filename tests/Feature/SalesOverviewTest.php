<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\LeaveRequest;
use App\Models\OdpHouse;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta'));
        $this->admin = User::factory()->role(Roles::ADMIN)->create();

        foreach ([['budi', 'Budi Santoso', 'Arya'], ['siti', 'Siti Aminah', 'Rudi'], ['joko', 'Joko Widodo', 'Arya']] as [$username, $name, $pic]) {
            User::factory()->role(Roles::SALES)->create(['username' => $username, 'name' => $name, 'pic' => $pic, 'provinsi' => 'Jawa Barat']);
        }
    }

    /** @param  list<array<string, mixed>>  $houses */
    private function attendance(string $username, string $date, string $status, array $houses = [], array $extra = []): Attendance
    {
        $a = Attendance::query()->create([
            'legacy_id' => "ABS-{$username}-{$date}", 'tanggal' => $date, 'username' => $username, 'nama_sales' => ucfirst($username), 'provinsi' => 'Jawa Barat',
            'jam_in' => '08:10:00', 'status_in' => $status, 'target_closing_hc' => 2,
            'aktual_wo' => collect($houses)->where('hasil', 'WO')->count(), 'aktual_hc' => collect($houses)->where('hasil', 'HC')->count(),
            'aktual_ditolak' => collect($houses)->where('hasil', 'Ditolak')->count(), ...$extra,
        ]);
        if ($houses) {
            $visit = AttendanceOdp::query()->create(['attendance_id' => $a->id, 'kode' => "ODP-{$username}", 'planned' => true, 'evidence_at' => now()]);
            foreach ($houses as $house) {
                OdpHouse::query()->create(['attendance_odp_id' => $visit->id, ...$house]);
            }
        }

        return $a;
    }

    public function test_overview_sums_the_range_with_charts_and_the_same_lists_as_the_daily_detail(): void
    {
        $this->attendance('budi', '2026-12-08', 'On Time', [
            ['hasil' => 'HC', 'cid' => 'SC-1001'], ['hasil' => 'WO', 'cid' => 'SC-1002'],
            ['hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Ibu Sari', 'no_hp' => '0812 3456 7890', 'tanggal_kembali' => '2026-12-12'],
        ]);
        $this->attendance('siti', '2026-12-09', 'Late', [['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Sudah pakai provider lain']]);
        $this->attendance('joko', '2026-12-09', 'On Time', [], ['odp_skip_reason' => 'Hujan deras seharian']);
        // Di luar 7 hari terakhir: tidak ikut dihitung.
        $this->attendance('budi', '2026-11-20', 'On Time', [['hasil' => 'HC', 'cid' => 'SC-OLD']]);
        LeaveRequest::query()->create(['legacy_id' => 'IZN-1', 'username' => 'joko', 'nama_sales' => 'Joko', 'pic' => 'Arya', 'tanggal_izin' => ['2026-12-08'], 'jumlah_hari' => 1, 'status' => 'Approved']);

        $page = $this->actingAs($this->admin)->get(route('attendance.overview'))->assertOk()
            ->assertSee('03 Des 2026 s/d 09 Des 2026')
            ->assertSee('Kehadiran per hari')->assertSee('Hasil rumah per hari')->assertSee('HC per sales')
            ->assertSee('SC-1001')->assertSee('SC-1002')->assertDontSee('SC-OLD')
            ->assertSee('Ibu Sari')->assertSee('Sudah pakai provider lain')->assertSee('Hujan deras seharian');

        $totals = $page->viewData('totals');
        $this->assertSame([3, 1, 1, 1, 4, 1], [$totals['hadir'], $totals['telat'], $totals['hc'], $totals['wo'], $totals['rumah'], $totals['izin']]);
        $this->assertEquals(['prospek' => 1, 'tidak_berminat' => 1], $page->viewData('houseSplit'));
        $this->assertSame(3, $page->viewData('activeSales'));

        // Per hari: 8 Des budi hadir dan joko izin, siti belum clock-in; 9 Des siti terlambat, joko tepat waktu.
        $days = collect($page->viewData('daily'))->keyBy(fn ($d) => $d['date']->toDateString());
        $this->assertCount(7, $days);
        $this->assertSame([1, 0, 1, 1, 1, 1, 1], array_values(array_intersect_key($days['2026-12-08'], array_flip(['tepat', 'telat', 'izin', 'belum', 'hc', 'wo', 'ditolak']))));
        $this->assertSame([1, 1, 0, 1, 0, 0, 1], array_values(array_intersect_key($days['2026-12-09'], array_flip(['tepat', 'telat', 'izin', 'belum', 'hc', 'wo', 'ditolak']))));
        $this->assertSame('budi', $page->viewData('perSales')->first()['user']->username);

        // Rentang sendiri dan filter PIC (pilihan PIC diambil dari akun PIC).
        User::factory()->role(Roles::PIC)->create(['name' => 'Arya']);
        $this->actingAs($this->admin)->get(route('attendance.overview', ['dari' => '2026-11-01', 'sampai' => '2026-11-30']))->assertOk()
            ->assertSee('SC-OLD')->assertDontSee('SC-1001');
        $arya = $this->actingAs($this->admin)->get(route('attendance.overview', ['rentang' => 'bulan-ini', 'pic' => 'Arya']))->assertOk();
        $this->assertSame(['budi', 'joko'], $arya->viewData('perSales')->pluck('user.username')->sort()->values()->all());
    }

    public function test_range_is_limited_and_pic_and_sales_see_only_what_they_may(): void
    {
        $this->attendance('budi', '2026-12-08', 'On Time', [['hasil' => 'HC', 'cid' => 'SC-1001']]);
        $this->attendance('siti', '2026-12-08', 'On Time', [['hasil' => 'HC', 'cid' => 'SC-2002']]);

        $long = $this->actingAs($this->admin)->get(route('attendance.overview', ['dari' => '2026-01-01', 'sampai' => '2026-12-09']))->assertOk()
            ->assertSee('Rentang paling panjang 92 hari');
        $this->assertSame('2026-09-09', $long->viewData('from')->toDateString());

        $pic = User::factory()->role(Roles::PIC)->create(['name' => 'Rudi']);
        $this->actingAs($pic)->get(route('attendance.overview'))->assertOk()->assertSee('SC-2002')->assertDontSee('SC-1001');

        $sales = User::query()->where('username', 'budi')->sole();
        $this->actingAs($sales)->get(route('attendance.overview'))->assertForbidden();
    }
}
