<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PicStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        CarbonImmutable::setTestNow('2026-12-07 10:00:00');

        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Santoso', 'pic' => 'Arya', 'stasiun' => 'Gambir']);
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina Marlina', 'pic' => 'Arya', 'stasiun' => 'Bekasi']);
        User::factory()->role(Roles::SALES)->create(['username' => 'dewi', 'name' => 'Dewi Lestari', 'pic' => 'Sinta', 'stasiun' => 'Depok']);
        User::factory()->role(Roles::SALES)->create(['username' => 'yoga', 'name' => 'Yoga Pratama', 'pic' => '', 'stasiun' => 'Bogor']);

        Attendance::query()->create(['legacy_id' => 'A1', 'tanggal' => '2026-12-07', 'username' => 'budi', 'nama_sales' => 'Budi Santoso', 'jam_in' => '08:00:00', 'status_in' => 'On Time', 'stasiun_in' => 'Gambir', 'aktual_hc' => 3]);
        Attendance::query()->create(['legacy_id' => 'A2', 'tanggal' => '2026-12-07', 'username' => 'rina', 'nama_sales' => 'Rina Marlina', 'jam_in' => '09:30:00', 'jam_out' => '17:30:00', 'status_in' => 'Late', 'aktual_hc' => 1]);
        LeaveRequest::query()->create([
            'legacy_id' => 'IZN-1', 'username' => 'dewi', 'nama_sales' => 'Dewi Lestari', 'pic' => 'Sinta', 'jenis' => 'Sakit',
            'tanggal_izin' => ['2026-12-07'], 'jumlah_hari' => 1, 'keterangan' => 'Demam tinggi', 'status' => 'Approved',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_admin_sees_stats_grouped_by_pic(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->get('/statistik-pic')->assertOk()
            ->assertSeeInOrder(['Arya', 'Sinta', 'Tanpa PIC'])
            ->assertSee('Detail sales')
            ->assertSee('STATISTIK PIC ARYA', false)
            ->assertSee('Budi Santoso')
            ->assertSee('Yoga Pratama');
    }

    public function test_pic_stats_can_be_copied_to_whatsapp(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $html = $this->actingAs($admin)->get('/statistik-pic?date=2026-12-07')->assertOk()->assertSee('Salin WhatsApp')->getContent();

        $this->assertStringContainsString('STATISTIK KEHADIRAN PER PIC', $html);
        $this->assertStringContainsString('Sales: *4* | Hadir: *2* (50%)', $html);
        $this->assertStringContainsString('*PIC Arya* - hadir 2/2 (100%)', $html);
        $this->assertStringNotContainsString('Sudah pulang', $html);
    }

    public function test_only_admin_can_open_pic_stats(): void
    {
        foreach ([Roles::PIC, Roles::SALES] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->get('/statistik-pic')->assertForbidden();
        }
    }

    public function test_attendance_whatsapp_report_lists_members_per_pic(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $html = $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()->assertSee('Salin ke WhatsApp')->getContent();

        $this->assertStringContainsString('LAPORAN ATTENDANCE HARIAN', $html);
        $this->assertStringContainsString('7 Desember 2026', $html);
        $this->assertStringContainsString('PIC Arya', $html);
        $this->assertStringContainsString('Clock-in: *2 sales*', $html);
        $this->assertStringContainsString('Terlambat: *1*', $html);
        $this->assertStringContainsString('Durasi    : 8 jam 0 menit', $html);
    }

    public function test_missing_whatsapp_report_separates_approved_leave(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $html = $this->actingAs($admin)->get('/attendance/belum?date=2026-12-07')->assertOk()->getContent();

        $this->assertStringContainsString('DAFTAR SALES BELUM CLOCK-IN', $html);
        $this->assertStringContainsString('Total belum clock-in: *1 sales*', $html);
        $this->assertStringContainsString('1. Yoga Pratama - Bogor', $html);
        $this->assertStringContainsString('SEDANG IZIN (DISETUJUI): 1 sales', $html);
        $this->assertStringContainsString('Dewi Lestari - Sakit (PIC Sinta)', $html);
    }
}
