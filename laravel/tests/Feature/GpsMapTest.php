<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GpsMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Santoso', 'pic' => 'Arya']);
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina </script>', 'pic' => 'Sinta']);

        Attendance::query()->create([
            'legacy_id' => 'ABS-1', 'tanggal' => '2026-12-01', 'username' => 'budi', 'nama_sales' => 'Budi Santoso', 'jam_in' => '08:00:00',
            'koordinat_in' => '-6.914744, 107.609810', 'stasiun' => 'Stasiun Bandung',
        ]);
        GpsTrack::query()->create([
            'attendance_legacy_id' => 'ABS-1', 'username' => 'budi', 'tanggal' => '2026-12-01', 'status_koneksi' => 'DISCONNECTED', 'total_titik' => 2, 'total_jarak_km' => 1.25,
            'waypoints' => [
                ['type' => 'CLOCK_IN', 'lat' => -6.9, 'lng' => 107.6, 'time' => '08:00:00', 'acc' => 5, 'note' => ''],
                ['type' => 'DISCONNECTED', 'lat' => -6.91, 'lng' => 107.61, 'time' => '09:00:00', 'acc' => 0, 'note' => 'putus'],
            ],
        ]);
        // Rina: data lama tanpa rute terinci, hanya koordinat clock-in dan clock-out.
        Attendance::query()->create([
            'legacy_id' => 'ABS-2', 'tanggal' => '2026-12-01', 'username' => 'rina', 'nama_sales' => 'Rina </script>', 'jam_in' => '08:00:00', 'jam_out' => '18:00:00',
            'koordinat_in' => '-7.25, 112.75', 'koordinat_out' => 'MANUAL oleh Admin Ani (2026-12-01 18:00:00): HP rusak',
        ]);
    }

    public function test_admin_sees_tracks_with_fallback_points_and_safe_json(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $response = $this->actingAs($admin)->get('/peta?date=2026-12-01')->assertOk()
            ->assertSee('Budi Santoso')->assertSee('Terputus');
        $tracks = $response->viewData('tracks')->keyBy('username');

        $this->assertSame('DISCONNECTED', $tracks['budi']['status']);
        $this->assertSame(1.25, $tracks['budi']['km']);
        $this->assertTrue($tracks['budi']['detail']);
        $this->assertFalse($tracks['rina']['detail']);
        $this->assertCount(1, $tracks['rina']['waypoints']);      // koordinat MANUAL diabaikan
        $this->assertSame('COMPLETED', $tracks['rina']['status']);
        // Nama berisi </script> harus lolos sebagai teks JSON yang di-escape, bukan menutup tag.
        $this->assertStringContainsString('Rina \u003C\/script\u003E', $response->getContent());
    }

    public function test_pic_only_sees_own_team_and_sales_is_forbidden(): void
    {
        $arya = User::factory()->role(Roles::PIC)->create(['name' => 'Arya', 'pic' => 'Arya']);

        $tracks = $this->actingAs($arya)->get('/peta?date=2026-12-01')->assertOk()->viewData('tracks');
        $this->assertSame(['budi'], $tracks->pluck('username')->all());

        $this->actingAs(User::factory()->role(Roles::SALES)->create())->get('/peta')->assertForbidden();
    }
}
