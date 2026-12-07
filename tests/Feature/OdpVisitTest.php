<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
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
use Tests\TestCase;

class OdpVisitTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    /** @var array<string, Odp> */
    private array $odps = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        Setting::put(Setting::MAX_CLOCK_IN, '09:00');
        Setting::put(Setting::MIN_CLOCK_OUT, '18:00');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:30:00', 'Asia/Jakarta'));

        $this->sales = User::factory()->role(Roles::SALES)->create([
            'username' => 'budi', 'name' => 'Budi', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung', 'pic' => 'Arya',
        ]);

        $bandung = Station::query()->create(['nama' => 'Stasiun Bandung', 'kota' => 'Bandung']);
        $jakarta = Station::query()->create(['nama' => 'Stasiun Gambir', 'kota' => 'Jakarta']);
        Station::query()->create(['nama' => 'Stasiun Kosong', 'kota' => 'Garut']);
        foreach ([
            'ODP-A' => [$bandung, -6.9, 107.6],
            'ODP-B' => [$bandung, -6.91, 107.61],
            'ODP-TANPA' => [$bandung, null, null],
            'ODP-GBR' => [$jakarta, -6.17, 106.83],
        ] as $kode => [$station, $lat, $lng]) {
            $this->odps[$kode] = Odp::query()->create(['station_id' => $station->id, 'kode' => $kode, 'odc' => 'ODC-1', 'latitude' => $lat, 'longitude' => $lng]);
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function clockIn(array $extra = [])
    {
        return $this->actingAs($this->sales)->post('/absen/in', [
            'stasiun_in' => ['Stasiun Bandung'], 'target_visit' => 2, 'visit_kemana_in' => 'Dago',
            'lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('selfie.jpg'), ...$extra,
        ]);
    }

    private function evidence(AttendanceOdp $visit, string $lat, string $lng, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->sales)->post("/absen/odp/{$visit->id}/evidence", [
            'lat' => $lat, 'lng' => $lng, 'foto' => UploadedFile::fake()->image('odp.jpg'),
        ]);
    }

    private function clockOut()
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 18:30:00', 'Asia/Jakarta'));

        return $this->actingAs($this->sales)->post('/absen/out', [
            'stasiun_out' => ['Stasiun Bandung'], 'visit_kemana_out' => 'Dago', 'aktual_wo' => 0, 'aktual_hc' => 0, 'pending_wo' => 0,
            'lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('selfie.jpg'),
        ]);
    }

    private function visit(string $kode): AttendanceOdp
    {
        return AttendanceOdp::query()->where('kode', $kode)->sole();
    }

    public function test_map_options_only_list_located_odps_of_the_checked_stations(): void
    {
        $this->odps['ODP-A']->ports()->createMany([['port' => 1, 'status' => 'Terisi'], ['port' => 2, 'status' => 'Kosong'], ['port' => 3, 'status' => 'Kosong']]);

        $response = $this->actingAs($this->sales)->getJson('/absen/odp?stasiun[]=Stasiun%20Bandung')->assertOk();

        $this->assertSame(['ODP-A', 'ODP-B'], $response->json('points.*.kode'));
        // Jumlah port per status untuk warna titik, sama dengan ODP Maps.
        $this->assertSame(['Terisi' => 1, 'Kosong' => 2, 'Isolir' => 0, 'Dismantle' => 0], $response->json('points.0.ports'));
    }

    public function test_clock_in_requires_an_odp_from_the_duty_stations(): void
    {
        $this->clockIn()->assertSessionHas('error');
        $this->clockIn(['odp_ids' => [$this->odps['ODP-GBR']->id]])->assertSessionHas('error');
        $this->assertSame(0, Attendance::query()->count());

        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]])->assertSessionHas('status');

        $plan = Attendance::query()->sole()->odpPlan();
        $this->assertSame(['ODP-A', 'ODP-B'], $plan->pluck('kode')->all());
        $this->assertSame('Stasiun Bandung', $plan->first()->stasiun);
    }

    public function test_clock_in_without_odp_is_allowed_when_the_station_has_no_located_odp(): void
    {
        $this->clockIn(['stasiun_in' => ['Stasiun Kosong']])->assertSessionHas('status');
        $this->assertSame(0, AttendanceOdp::query()->count());

        // Tanpa plan, clock-out tidak menunggu evidence.
        $this->clockOut()->assertSessionHas('status');
    }

    public function test_evidence_is_rejected_when_far_from_the_odp(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $visit = $this->visit('ODP-A');

        // Sekitar 1,1 km dari ODP-A.
        $this->evidence($visit, '-6.91', '107.6')->assertSessionHas('error');
        $this->assertNull($visit->fresh()->evidence_at);

        // Jarak maksimal bisa dilonggarkan Admin.
        Setting::put(Setting::ODP_RADIUS, '1500');
        $this->evidence($visit, '-6.91', '107.6')->assertSessionHas('status');
        $this->assertNotNull($visit->fresh()->evidence_at);
    }

    public function test_evidence_near_the_odp_stores_photo_and_distance(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $visit = $this->visit('ODP-A');
        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertSee('Kirim evidence')->assertSee('Clock-out terkunci sampai evidence ODP lengkap');

        // Sekitar 33 m dari ODP-A.
        $this->evidence($visit, '-6.9003', '107.6')->assertSessionHas('status');

        $visit->refresh();
        $this->assertEqualsWithDelta(33, $visit->jarak_m, 2);
        Storage::disk('local')->assertExists($visit->foto);
    }

    public function test_only_the_owner_can_send_evidence(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $rina = User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'provinsi' => 'Jawa Barat']);

        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6', $rina)->assertNotFound();
    }

    public function test_clock_out_waits_for_evidence_of_every_odp_in_the_visit_list(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]]);
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6')->assertSessionHas('status');

        $this->clockOut()->assertSessionHas('error');
        $this->assertNull(Attendance::query()->sole()->jam_out);

        // ODP-B batal dikunjungi: tetap tercatat sebagai plan, tetapi tidak lagi ditunggu.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->sales)->delete('/absen/odp/'.$this->visit('ODP-B')->id)->assertSessionHas('status');
        $this->assertNotNull($this->visit('ODP-B')->removed_at);

        $this->clockOut()->assertSessionHas('status');
        $record = Attendance::query()->sole()->load('odpVisits');
        $this->assertSame(2, $record->odpPlan()->count());
        $this->assertSame(['ODP-A'], $record->odpDone()->pluck('kode')->all());
    }

    public function test_added_odp_also_needs_evidence_and_removing_every_planned_odp_blocks_clock_out(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $this->actingAs($this->sales)->delete('/absen/odp/'.$this->visit('ODP-A')->id);

        $this->clockOut()->assertSessionHas('error');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->sales)->post('/absen/odp', ['odp_ids' => [$this->odps['ODP-B']->id]])->assertSessionHas('status');
        $added = $this->visit('ODP-B');
        $this->assertFalse($added->planned);

        $this->clockOut()->assertSessionHas('error');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->evidence($added, '-6.91', '107.61')->assertSessionHas('status');
        $this->clockOut()->assertSessionHas('status');
    }

    public function test_manual_attendance_records_odp_plan_and_actual_without_photos(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $post = fn (array $data) => $this->actingAs($admin)->post('/attendance/manual', $data + [
            'user_id' => $this->sales->id, 'tanggal' => '2026-12-06', 'alasan' => 'HP rusak',
        ]);

        $post(['type' => 'IN', 'jam' => '08:00', 'odp' => 'ODP-A, ODP-TIDAK-ADA'])->assertSessionHas('error');
        $this->assertSame(0, Attendance::query()->count());

        $post(['type' => 'IN', 'jam' => '08:00', 'odp' => "ODP-A\nODP-B"])->assertSessionHas('status');
        $post(['type' => 'OUT', 'jam' => '18:00', 'odp' => 'ODP-B ODP-GBR'])->assertSessionHas('status');

        $record = Attendance::query()->sole()->load('odpVisits');
        $this->assertSame(['ODP-A', 'ODP-B'], $record->odpPlan()->pluck('kode')->all());
        $this->assertSame(['ODP-B', 'ODP-GBR'], $record->odpDone()->pluck('kode')->all());
        $this->assertTrue($record->odpDone()->every(fn (AttendanceOdp $v) => $v->manual && $v->foto === null));
    }

    public function test_monitoring_tables_show_planned_and_visited_odps(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]]);
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6');
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()
            ->assertSee('ODP-B')->assertSee(route('attendance.odp-photo', $this->visit('ODP-A')), false);
        // ODP-B direncanakan tetapi belum ada evidence, jadi tidak cocok dengan filter kolom ODP evidence.
        $this->actingAs($admin)->get('/attendance?date=2026-12-07&f[odp_aktual]=ODP-B')->assertSee('Tidak ada baris yang cocok dengan filter kolom');
        $this->actingAs($admin)->get('/attendance/semua?f[odp_plan]=ODP-B')->assertSee('ODP-A');
        $this->actingAs($admin)->get(route('attendance.odp-photo', $this->visit('ODP-A')))->assertOk();
    }
}
