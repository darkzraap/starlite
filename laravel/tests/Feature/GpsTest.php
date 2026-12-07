<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Setting;
use App\Models\User;
use App\Support\Geo;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GpsTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        Setting::put(Setting::MAX_CLOCK_IN, '09:00');
        Setting::put(Setting::MIN_CLOCK_OUT, '18:00');
        $this->sales = User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi', 'provinsi' => 'Jawa Barat', 'pic' => 'Arya']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function clockIn(): Attendance
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:30:00', 'Asia/Jakarta'));
        $this->actingAs($this->sales)->post('/absen/in', [
            'stasiun_in' => ['Stasiun Bandung'], 'target_visit' => 5, 'visit_kemana_in' => 'Pasar', 'lat' => '-6.914744', 'lng' => '107.609810',
            'foto' => UploadedFile::fake()->image('s.jpg', 600, 800),
        ])->assertSessionHas('status');

        return Attendance::query()->sole();
    }

    private function sync(Attendance $a, array $points, string $status = 'CONNECTED')
    {
        return $this->actingAs($this->sales)->postJson('/absen/gps', ['absen' => $a->legacy_id, 'status' => $status, 'points' => $points]);
    }

    private function point(string $type, float $lat, float $lng, string $time): array
    {
        return ['type' => $type, 'lat' => $lat, 'lng' => $lng, 'time' => $time, 'acc' => 12, 'note' => ''];
    }

    public function test_clock_in_starts_the_route_with_the_first_point(): void
    {
        $a = $this->clockIn();

        $track = GpsTrack::query()->sole();
        $this->assertSame($a->legacy_id, $track->attendance_legacy_id);
        $this->assertSame('CONNECTED', $track->status_koneksi);
        $this->assertSame('CLOCK_IN', $track->waypoints[0]['type']);
        $this->assertSame('08:30:00', $track->waypoints[0]['time']);
    }

    public function test_sync_merges_points_skips_duplicates_and_sums_distance(): void
    {
        $a = $this->clockIn();

        // Sekitar 1,1 km ke utara per 0,01 derajat lintang.
        $this->sync($a, [
            $this->point('TRACK', -6.904744, 107.609810, '08:40:00'),
            $this->point('TRACK', -6.904744, 107.609810, '08:40:00'),   // jam sama: dibuang
            $this->point('TRACK', -6.894744, 107.609810, '08:50:00'),
        ])->assertOk()->assertJson(['status' => 'CONNECTED', 'titik' => 3]);

        $track = GpsTrack::query()->sole();
        $this->assertEqualsWithDelta(2.22, (float) $track->total_jarak_km, 0.03);

        // Titik putus dan sambung selalu disimpan walau jamnya sama.
        $this->sync($a, [
            $this->point('DISCONNECTED', -6.894744, 107.609810, '08:50:00'),
            $this->point('RECONNECTED', -6.894744, 107.609810, '08:50:00'),
        ], 'DISCONNECTED')->assertOk()->assertJson(['status' => 'DISCONNECTED', 'titik' => 5]);
    }

    public function test_sync_is_limited_to_own_open_attendance(): void
    {
        $a = $this->clockIn();
        $other = User::factory()->role(Roles::SALES)->create(['username' => 'rina']);

        $this->actingAs($other)->postJson('/absen/gps', ['absen' => $a->legacy_id, 'status' => 'CONNECTED', 'points' => []])->assertStatus(409);
        $this->actingAs($this->sales)->postJson('/absen/gps', ['absen' => $a->legacy_id, 'status' => 'CONNECTED', 'points' => [['type' => 'HACK', 'lat' => 999, 'lng' => 0, 'time' => '1']]])->assertStatus(422);
        $this->actingAs(User::factory()->role(Roles::ADMIN)->create())->postJson('/absen/gps', [])->assertForbidden();
    }

    public function test_clock_out_is_blocked_while_gps_is_disconnected_and_closes_the_route(): void
    {
        $a = $this->clockIn();
        $this->sync($a, [$this->point('DISCONNECTED', -6.9, 107.6, '10:00:00')], 'DISCONNECTED')->assertOk();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 18:10:00', 'Asia/Jakarta'));
        $out = fn () => $this->actingAs($this->sales)->post('/absen/out', [
            'stasiun_out' => ['Stasiun Bandung'], 'visit_kemana_out' => 'Pasar', 'aktual_wo' => 1, 'aktual_hc' => 1, 'pending_wo' => 0,
            'cid' => ['C-1'], 'lat' => '-6.90', 'lng' => '107.60', 'foto' => UploadedFile::fake()->image('o.jpg', 600, 800),
        ]);

        $out()->assertSessionHas('error');
        $this->assertNull($a->fresh()->jam_out);

        $this->sync($a, [$this->point('RECONNECTED', -6.9, 107.6, '18:05:00')], 'CONNECTED')->assertOk();
        $out()->assertSessionHas('status');

        $track = GpsTrack::query()->sole();
        $this->assertSame('COMPLETED', $track->status_koneksi);
        $this->assertSame('CLOCK_OUT', collect($track->waypoints)->last()['type']);
        $this->sync($a, [$this->point('TRACK', -6.9, 107.6, '18:20:00')])->assertStatus(409);
    }

    public function test_geo_helpers(): void
    {
        $this->assertEqualsWithDelta(111.19, Geo::distanceKm(0, 0, 1, 0), 0.05);
        // Lompatan di atas 50 km dianggap anomali dan titik nol diabaikan.
        $this->assertSame(0.0, Geo::routeKm([['lat' => 0, 'lng' => 0], ['lat' => -6.9, 'lng' => 107.6], ['lat' => 10, 'lng' => 107.6]]));
        $this->assertSame(['lat' => -6.914744, 'lng' => 107.60981], Geo::parse('-6.914744, 107.609810'));
        $this->assertNull(Geo::parse('MANUAL oleh Admin Ani (2026-12-05 10:00:00): HP rusak'));
    }
}
