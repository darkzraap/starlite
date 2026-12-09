<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class GajiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        $this->admin = User::factory()->role(Roles::ADMIN)->create();
        $this->budi = User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Santoso', 'pic' => 'Arya']);
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina Marlina', 'pic' => 'Sinta']);

        // Budi: 30 hari x 2 HC = 60 HC, tepat target.
        for ($i = 1; $i <= 30; $i++) {
            Attendance::query()->create([
                'legacy_id' => "B{$i}", 'tanggal' => sprintf('2026-11-%02d', $i), 'username' => 'budi', 'nama_sales' => 'Budi Santoso',
                'jam_in' => '08:00:00', 'jam_out' => '18:00:00', 'aktual_hc' => 2,
            ]);
        }
        Attendance::query()->create(['legacy_id' => 'R1', 'tanggal' => '2026-11-03', 'username' => 'rina', 'nama_sales' => 'Rina Marlina', 'jam_in' => '08:00:00', 'jam_out' => '18:00:00', 'aktual_hc' => 10]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_admin_sees_ranked_salary_summary(): void
    {
        $this->actingAs($this->admin)->get('/gaji?bulan=11&tahun=2026')->assertOk()
            ->assertSee('Gaji sales November 2026')
            ->assertSee('Rp 4.000.000')   // Budi capai target
            ->assertSee('Rp 500.000')     // Rina 10 HC x 50.000
            ->assertSee('Rp 4.500.000');  // total
    }

    public function test_salary_export_lists_pay_breakdown_per_sales(): void
    {
        $this->actingAs($this->admin)->get('/gaji?bulan=11&tahun=2026')->assertSee(e(route('gaji.export', ['bulan' => 11, 'tahun' => 2026])), false);

        $response = $this->actingAs($this->admin)->get('/gaji/export?bulan=11&tahun=2026')->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xml = $this->sheetXml($response);
        $this->assertStringContainsString('Hitung Gaji Sales · November 2026', $xml);
        $this->assertStringContainsString('Budi Santoso', $xml);
        $this->assertStringContainsString('Capai target', $xml);
        $this->assertStringContainsString('<v>4000000</v>', $xml);
        $this->assertStringContainsString('<v>500000</v>', $xml);

        $this->assertStringNotContainsString('Budi Santoso', $this->sheetXml($this->actingAs($this->admin)->get('/gaji/export?bulan=11&tahun=2026&f[sales]=rina')));
        $this->actingAs(User::factory()->role(Roles::PIC)->create())->get('/gaji/export')->assertForbidden();
    }

    public function test_only_admin_can_open_salary(): void
    {
        foreach ([Roles::PIC, Roles::SALES] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->get('/gaji')->assertForbidden();
        }
        $this->actingAs($this->admin)->put("/gaji/{$this->budi->id}/tanggal-masuk", ['tanggal_masuk' => '2026-11-16'])->assertSessionHas('status');
        $this->assertSame('2026-11-16', $this->budi->fresh()->tanggal_masuk->toDateString());
    }

    public function test_join_date_changes_target_and_can_be_cleared(): void
    {
        $this->actingAs($this->admin)->put("/gaji/{$this->budi->id}/tanggal-masuk", ['tanggal_masuk' => '2026-11-21']);

        // 10 hari aktif x 2 = target 20, Budi punya 60 HC yang tetap dihitung (hanya 60 HC dasar, tanpa tier).
        $this->actingAs($this->admin)->get('/gaji?bulan=11&tahun=2026')->assertOk()->assertSee('10 hari x 2');

        $this->actingAs($this->admin)->put("/gaji/{$this->budi->id}/tanggal-masuk", ['tanggal_masuk' => ''])->assertSessionHas('status');
        $this->assertNull($this->budi->fresh()->tanggal_masuk);
    }

    public function test_joining_after_the_period_shows_no_pay(): void
    {
        $this->budi->update(['tanggal_masuk' => '2027-01-10']);

        $this->actingAs($this->admin)->get('/gaji?bulan=11&tahun=2026')->assertOk()
            ->assertSee('padahal ada 60 HC tercatat');
    }

    public function test_calendar_detail_shows_leave_and_breakdown(): void
    {
        LeaveRequest::query()->create([
            'legacy_id' => 'IZN-1', 'username' => 'rina', 'nama_sales' => 'Rina Marlina', 'tanggal_izin' => ['2026-11-05'],
            'jumlah_hari' => 1, 'jenis' => 'Sakit', 'status' => 'Approved',
        ]);

        $this->actingAs($this->admin)->get('/gaji?bulan=11&tahun=2026&sales=rina')->assertOk()
            ->assertSee('Rina Marlina')->assertSee('4. Perhitungan')->assertSee('tidak capai')
            ->assertSee('Kurang 46 HC')->assertSee('Izin');
    }

    /** Isi sheet pertama dari unduhan Excel. */
    private function sheetXml(TestResponse $response): string
    {
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        return $xml;
    }
}
