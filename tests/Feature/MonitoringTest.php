<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $budi;

    private User $rina;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        $this->budi = User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Santoso', 'pic' => 'Arya / David']);
        $this->rina = User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina Marlina', 'pic' => 'Sinta']);
        User::factory()->role(Roles::SALES)->create(['username' => 'andi', 'name' => 'Andi Wijaya', 'pic' => 'Arya']);

        Storage::disk('local')->put('absensi/budi/2026-12-01/CLOCK_IN.jpg', 'jpg');
        Attendance::query()->create([
            'legacy_id' => 'ABS-1', 'tanggal' => '2026-12-01', 'username' => 'budi', 'nama_sales' => 'Budi Santoso',
            'jam_in' => '09:20:00', 'status_in' => 'Late', 'foto_in' => 'absensi/budi/2026-12-01/CLOCK_IN.jpg',
        ]);
        Attendance::query()->create([
            'legacy_id' => 'ABS-2', 'tanggal' => '2026-12-01', 'username' => 'rina', 'nama_sales' => 'Rina Marlina',
            'jam_in' => '08:00:00', 'status_in' => 'On Time', 'jam_out' => '18:10:00', 'foto_in' => 'https://drive.google.com/file/d/abc',
        ]);
        LeaveRequest::query()->create([
            'legacy_id' => 'IZN-1', 'username' => 'andi', 'nama_sales' => 'Andi Wijaya', 'tanggal_izin' => ['2026-12-01'],
            'jumlah_hari' => 1, 'jenis' => 'Sakit', 'status' => 'Approved',
        ]);
    }

    public function test_admin_sees_all_attendance_with_counts(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->get('/attendance?date=2026-12-01')->assertOk()
            ->assertSee('Budi Santoso')->assertSee('Rina Marlina')->assertSee('Terlambat');
        $this->actingAs($admin)->get('/attendance?date=2026-12-01&status=telat')->assertOk()
            ->assertSee('Budi Santoso')->assertDontSee('Rina Marlina');
        $this->actingAs($admin)->get('/attendance/belum?date=2026-12-01')->assertOk()
            ->assertSee('Andi Wijaya')->assertSee('Izin: Sakit')->assertDontSee('Rina Marlina');
    }

    public function test_pic_only_sees_own_sales(): void
    {
        $arya = User::factory()->role(Roles::PIC)->create(['name' => 'Arya', 'pic' => 'Arya']);

        $this->actingAs($arya)->get('/attendance?date=2026-12-01')->assertOk()
            ->assertSee('Budi Santoso')->assertDontSee('Rina Marlina');
        $this->actingAs($arya)->get('/attendance/belum?date=2026-12-01')->assertOk()->assertSee('Andi Wijaya');
    }

    public function test_photo_access_is_limited(): void
    {
        $budiRecord = Attendance::query()->where('legacy_id', 'ABS-1')->sole();
        $rinaRecord = Attendance::query()->where('legacy_id', 'ABS-2')->sole();
        $sinta = User::factory()->role(Roles::PIC)->create(['name' => 'Sinta']);

        $this->actingAs($this->budi)->get("/attendance/{$budiRecord->id}/foto/in")->assertOk();
        $this->actingAs($this->rina)->get("/attendance/{$budiRecord->id}/foto/in")->assertForbidden();
        $this->actingAs($sinta)->get("/attendance/{$budiRecord->id}/foto/in")->assertForbidden();
        $this->actingAs($sinta)->get("/attendance/{$rinaRecord->id}/foto/in")->assertRedirect('https://drive.google.com/file/d/abc');
        $this->actingAs($sinta)->get("/attendance/{$rinaRecord->id}/foto/in?preview=1")->assertRedirect('https://drive.google.com/thumbnail?id=abc&sz=w1000');
        $this->actingAs($this->budi)->get("/attendance/{$budiRecord->id}/foto/out")->assertNotFound();
    }

    public function test_all_database_filters_and_scopes_by_pic(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $arya = User::factory()->role(Roles::PIC)->create(['name' => 'Arya', 'pic' => 'Arya']);

        $this->actingAs($admin)->get('/attendance/semua')->assertOk()->assertSee('Budi Santoso')->assertSee('Rina Marlina');
        $this->actingAs($admin)->get('/attendance/semua?masuk=Late')->assertOk()->assertSee('Budi Santoso')->assertDontSee('Rina Marlina');
        $this->actingAs($admin)->get('/attendance/semua?pulang=selesai')->assertOk()->assertSee('Rina Marlina')->assertDontSee('Budi Santoso');
        $this->actingAs($admin)->get('/attendance/semua?dari=2026-12-02')->assertOk()->assertDontSee('Budi Santoso');
        $this->actingAs($arya)->get('/attendance/semua')->assertOk()->assertSee('Budi Santoso')->assertDontSee('Rina Marlina');
        $this->actingAs($this->budi)->get('/attendance/semua')->assertForbidden();
    }

    public function test_rekap_counts_attendance_leave_and_missing_days(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $rows = $this->actingAs($admin)->get('/rekap?dari=2026-12-01&sampai=2026-12-03')->assertOk()
            ->viewData('rows')->keyBy(fn ($r) => $r['user']->username);

        $this->assertSame(1, $rows['budi']['hadir']);
        $this->assertSame(1, $rows['budi']['telat']);
        $this->assertSame(1, $rows['budi']['belum_out']);
        $this->assertSame(2, $rows['budi']['belum_in']);   // 3 hari - 1 hadir
        $this->assertSame(1, $rows['rina']['lengkap']);
        $this->assertSame(1, $rows['andi']['izin']);
        $this->assertSame(2, $rows['andi']['belum_in']);   // 3 hari - 1 izin - 0 hadir
        $this->actingAs($this->budi)->get('/rekap')->assertForbidden();
    }

    public function test_rekap_export_follows_period_and_column_filter(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/rekap?dari=2026-12-01&sampai=2026-12-03')->assertSee(e(route('rekap.export', ['dari' => '2026-12-01', 'sampai' => '2026-12-03'])), false);

        $response = $this->actingAs($admin)->get('/rekap/export?dari=2026-12-01&sampai=2026-12-03&f[sales]=budi')->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xml = $this->sheetXml($response);
        $this->assertStringContainsString('Rekap Akumulasi', $xml);
        $this->assertStringContainsString('Budi Santoso', $xml);
        $this->assertStringNotContainsString('Rina Marlina', $xml);

        $this->actingAs($this->budi)->get('/rekap/export')->assertForbidden();
    }

    public function test_sales_cannot_open_monitoring(): void
    {
        $this->actingAs($this->budi)->get('/attendance')->assertForbidden();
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
