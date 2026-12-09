<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Odp;
use App\Models\Setting;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LateClockOutTest extends TestCase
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
        $this->sales = User::factory()->role(Roles::SALES)->create([
            'username' => 'budi', 'name' => 'Budi', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung', 'pic' => 'Arya',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $jakartaTime): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($jakartaTime, 'Asia/Jakarta'));
    }

    private function clockIn(array $extra = []): TestResponse
    {
        return $this->actingAs($this->sales)->post('/absen/in', [
            'stasiun_in' => ['Stasiun Bandung'], 'target_visit' => 2, 'visit_kemana_in' => 'Dago',
            'lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('selfie.jpg'), ...$extra,
        ]);
    }

    private function lateOut(array $extra = []): TestResponse
    {
        return $this->actingAs($this->sales)->post('/absen/out-susulan', [
            'alasan_susulan' => 'Baterai HP habis saat masih di lapangan', 'lat' => '-6.95', 'lng' => '107.65',
            'foto' => UploadedFile::fake()->image('selfie.jpg'), ...$extra,
        ]);
    }

    public function test_forgotten_clock_out_must_be_sent_before_the_next_clock_in(): void
    {
        $this->at('2026-12-07 08:30:00');
        $this->clockIn()->assertSessionHas('status');
        $record = Attendance::query()->sole();

        $this->at('2026-12-08 07:45:00');
        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertSee('Selesaikan clock-out kemarin (Senin, 7 Des)')->assertSee('Alasan tidak clock-out kemarin (Senin, 7 Des)');
        $this->clockIn()->assertSessionHas('error', 'Selesaikan dulu clock-out kemarin (Senin, 7 Des), baru bisa clock-in hari ini.');
        $this->assertSame(1, Attendance::query()->count());

        $this->lateOut(['alasan_susulan' => ''])->assertSessionHasErrors('alasan_susulan');
        $this->lateOut()->assertRedirect('/absen')
            ->assertSessionHas('status', 'Clock-out susulan Senin, 7 Des tercatat. Sekarang kamu bisa clock-in hari ini.');

        $record->refresh();
        $this->assertSame(['07:45:00', 'Susulan', 'Baterai HP habis saat masih di lapangan'], [$record->jam_out, $record->status_out, $record->late_out_reason]);
        $this->assertTrue($record->isLateOut());
        $this->assertNotNull($record->late_out_at);
        Storage::disk('local')->assertExists($record->foto_out);
        $this->assertSame('COMPLETED', GpsTrack::query()->sole()->status_koneksi);

        $this->lateOut()->assertSessionHas('error', 'Tidak ada clock-out yang tertunda.');
        $this->clockIn()->assertSessionHas('status');

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()->assertSee('Clock-out susulan');
        $this->actingAs($admin)->get('/attendance?date=2026-12-07&f[status]=susulan')->assertSee('Budi');
        $this->actingAs($admin)->get('/attendance/semua?f[status]=susulan')->assertSee('Budi');
    }

    public function test_late_clock_out_asks_for_an_odp_reason_when_that_day_has_no_evidence(): void
    {
        $station = Station::query()->create(['nama' => 'Stasiun Bandung', 'kota' => 'Bandung']);
        $odp = Odp::query()->create(['station_id' => $station->id, 'kode' => 'ODP-A', 'odc' => 'ODC-1', 'latitude' => -6.9, 'longitude' => 107.6]);

        $this->at('2026-12-04 08:30:00');
        $this->clockIn(['odp_ids' => [$odp->id]])->assertSessionHas('status');

        $this->at('2026-12-07 08:00:00');
        $this->actingAs($this->sales)->get('/absen')->assertOk()->assertSee('Selesaikan clock-out Jumat, 4 Des')->assertSee('Alasan tidak ada kunjungan ODP');
        $this->lateOut()->assertSessionHas('error', 'Tanggal itu belum ada evidence ODP. Isi alasan tidak ada kunjungan ODP.');

        $this->lateOut(['alasan_odp' => 'Akses ke ODP tertutup banjir'])->assertSessionHas('status');
        $record = Attendance::query()->sole();
        $this->assertSame(['Susulan', 'Akses ke ODP tertutup banjir', 'Stasiun Bandung'], [$record->status_out, $record->odp_skip_reason, $record->stasiun_out]);
    }
}
