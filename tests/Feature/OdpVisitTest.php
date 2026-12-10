<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\Odp;
use App\Models\OdpPort;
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

    private function clockIn(array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->sales)->post('/absen/in', [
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

    private function house(AttendanceOdp $visit)
    {
        return $this->actingAs($this->sales)->post("/absen/odp/{$visit->id}/rumah", ['hasil' => 'HC', 'cid' => 'CID-'.$visit->id, 'lat' => '-6.9', 'lng' => '107.6']);
    }

    private function clockOut()
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 18:30:00', 'Asia/Jakarta'));

        return $this->actingAs($this->sales)->post('/absen/out', [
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

        // Tanpa titik ODP, clock-out tidak menunggu data rumah.
        $this->clockOut()->assertSessionHas('status');
    }

    public function test_clock_out_needs_odp_again_once_the_station_gets_located_odps_after_clock_in(): void
    {
        $kosong = Station::query()->where('nama', 'Stasiun Kosong')->sole();
        $odp = Odp::query()->create(['station_id' => $kosong->id, 'kode' => 'ODP-K', 'odc' => 'ODC-K']);
        $this->clockIn(['stasiun_in' => ['Stasiun Kosong']])->assertSessionHas('status');
        $this->assertSame(0, AttendanceOdp::query()->count());

        // Admin melengkapi titik koordinat setelah sales clock-in: clock-out kembali wajib ODP atau alasan.
        $odp->update(['latitude' => -7.2, 'longitude' => 107.9]);
        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertSee('Clock-out terkunci')->assertSee('Titik ODP di stasiun bertugasmu sekarang sudah tersedia')
            ->assertSee('data-dialog-open="odpAddDialog"', false);
        $this->clockOut()->assertSessionHas('error');
        $this->assertNull(Attendance::query()->sole()->jam_out);

        $this->actingAs($this->sales)->post('/absen/odp', ['odp_ids' => [$odp->id]])->assertSessionHas('status');
        $this->actingAs($this->sales)->post('/absen/odp/alasan', ['alasan' => 'Akses ke lokasi ODP tertutup banjir'])->assertSessionHas('status');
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
            ->assertSee('Kirim evidence')->assertSee('Clock-out terkunci');

        // Sekitar 33 m dari ODP-A.
        $this->evidence($visit, '-6.9003', '107.6')->assertSessionHas('status');

        $visit->refresh();
        $this->assertEqualsWithDelta(33, $visit->jarak_m, 2);
        Storage::disk('local')->assertExists($visit->foto);
    }

    public function test_actual_station_is_filled_as_soon_as_evidence_is_sent(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $this->assertNull(Attendance::query()->sole()->stasiun_out);

        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6')->assertSessionHas('status');
        $record = Attendance::query()->sole();
        $this->assertSame(['Stasiun Bandung', null], [$record->stasiun_out, $record->jam_out]);

        // ODP-nya dihapus: stasiun aktual ikut kosong lagi.
        $this->actingAs($this->sales)->delete('/absen/odp/'.$this->visit('ODP-A')->id)->assertSessionHas('status');
        $this->assertNull(Attendance::query()->sole()->stasiun_out);
    }

    public function test_only_the_owner_can_send_evidence(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $rina = User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'provinsi' => 'Jawa Barat']);

        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6', $rina)->assertNotFound();
    }

    public function test_clock_out_needs_at_least_one_recorded_house(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]]);

        $this->clockOut()->assertSessionHas('error');
        $this->assertNull(Attendance::query()->sole()->jam_out);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6')->assertSessionHas('status');

        // Evidence saja belum cukup.
        $this->clockOut()->assertSessionHas('error', 'Catat minimal 1 rumah, atau isi alasan tidak ada rumah, sebelum clock-out.');
        $this->assertNull(Attendance::query()->sole()->jam_out);

        // Satu rumah cukup; ODP-B tercatat tidak dikunjungi.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:30:00', 'Asia/Jakarta'));
        $this->house($this->visit('ODP-A'))->assertSessionHas('status');
        $this->clockOut()->assertSessionHas('status');
        $record = Attendance::query()->sole()->load('odpVisits');
        $this->assertSame(2, $record->odpPlan()->count());
        $this->assertSame(['ODP-A'], $record->odpDone()->pluck('kode')->all());
        $this->assertSame('Tidak dikunjungi', $this->visit('ODP-B')->statusLabel(true));
    }

    public function test_added_odp_counts_as_the_actual_visit(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $this->actingAs($this->sales)->delete('/absen/odp/'.$this->visit('ODP-A')->id);
        $this->clockOut()->assertSessionHas('error');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->sales)->post('/absen/odp', ['odp_ids' => [$this->odps['ODP-B']->id]])->assertSessionHas('status');
        $added = $this->visit('ODP-B');
        $this->assertFalse($added->planned);
        $this->evidence($added, '-6.91', '107.61')->assertSessionHas('status');
        $this->house($added)->assertSessionHas('status');

        $this->clockOut()->assertSessionHas('status');
    }

    public function test_reason_still_unlocks_clock_out_when_evidence_exists_without_a_house(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6')->assertSessionHas('status');
        $this->actingAs($this->sales)->get('/absen')->assertSee('Clock-out terkunci')->assertSee('Tidak bisa mengunjungi rumah hari ini?');

        $this->actingAs($this->sales)->post('/absen/odp/alasan', ['alasan' => 'Seluruh rumah di sekitar ODP kosong'])->assertSessionHas('status');
        $this->house($this->visit('ODP-A'))->assertSessionHas('error');
        $this->clockOut()->assertSessionHas('status');
    }

    public function test_reason_for_not_visiting_any_odp_unlocks_clock_out(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]]);
        $this->actingAs($this->sales)->get('/absen')->assertSee('Tidak ada rumah dikunjungi');

        $this->actingAs($this->sales)->post('/absen/odp/alasan', ['alasan' => 'banjir'])->assertSessionHasErrors('alasan');
        $this->actingAs($this->sales)->post('/absen/odp/alasan', ['alasan' => 'Akses ke lokasi ODP tertutup banjir'])->assertSessionHas('status');

        // Hari ini dinyatakan tanpa kunjungan ODP: tambah ODP dan evidence ditolak, tombolnya disembunyikan.
        $this->actingAs($this->sales)->post('/absen/odp', ['odp_ids' => [$this->odps['ODP-B']->id]])->assertSessionHas('error');
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6')->assertSessionHas('error');
        $this->assertSame(1, AttendanceOdp::query()->count());
        $this->assertNull($this->visit('ODP-A')->evidence_at);
        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertDontSee('data-dialog-open="odpAddDialog"', false)->assertDontSee('data-dialog-open="odpEvidenceDialog"', false);

        // Alasan dihapus lagi: clock-out kembali menunggu evidence.
        $this->actingAs($this->sales)->delete('/absen/odp/alasan')->assertSessionHas('status');
        $this->clockOut()->assertSessionHas('error');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->sales)->post('/absen/odp/alasan', ['alasan' => 'Akses ke lokasi ODP tertutup banjir']);
        $this->clockOut()->assertSessionHas('status');

        $record = Attendance::query()->sole();
        $this->assertSame('Akses ke lokasi ODP tertutup banjir', $record->odp_skip_reason);

        // Setelah clock-out alasan tidak bisa diubah lagi.
        $this->actingAs($this->sales)->delete('/absen/odp/alasan')->assertSessionHas('error');
        $this->assertNotNull($record->fresh()->odp_skip_reason);

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertSee('Tanpa rumah')->assertSee('Akses ke lokasi ODP tertutup banjir');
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

    public function test_deleting_odp_track_data_keeps_the_visit_history(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]]);
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6');
        $photo = $this->visit('ODP-A')->foto;
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->delete(route('odp.destroy-all', Station::query()->where('nama', 'Stasiun Bandung')->sole()))->assertSessionHas('status');

        $this->assertSame(0, Odp::query()->where('kode', 'ODP-A')->count());
        $a = $this->visit('ODP-A');
        $this->assertNull($a->odp_id);
        $this->assertSame(['Stasiun Bandung', -6.9, 107.6], [$a->stasiun, $a->odp_lat, $a->odp_lng]);
        $this->assertNotNull($a->evidence_at);
        Storage::disk('local')->assertExists($photo);

        // ODP-B belum ada evidence: masih bisa dikirim karena jarak dicek ke titik yang disalin saat clock-in.
        $this->evidence($this->visit('ODP-B'), '-6.91', '107.61')->assertSessionHas('status');
        $this->house($this->visit('ODP-B'))->assertSessionHas('status');
        $this->clockOut()->assertSessionHas('status');

        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()
            ->assertSee('Detail ODP')->assertSee('https://www.google.com/maps?q=-6.9,107.6', false)->assertSee('Dikunjungi');
    }

    public function test_evidence_keeps_the_port_status_at_that_moment(): void
    {
        $odp = $this->odps['ODP-A'];
        $first = OdpPort::query()->create(['odp_id' => $odp->id, 'port' => 1, 'status' => 'Terisi', 'id_pelanggan' => 'PLG-001', 'sn_ont' => 'ZTEG123']);
        OdpPort::query()->create(['odp_id' => $odp->id, 'port' => 2, 'status' => 'Kosong']);

        $this->clockIn(['odp_ids' => [$odp->id]]);
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6')->assertSessionHas('status');

        // Port berubah di ODP Track setelah kunjungan: riwayat tetap memakai status saat evidence.
        $first->update(['status' => 'Isolir']);
        $visit = $this->visit('ODP-A');
        $this->assertSame(['Terisi', 'Kosong'], array_column($visit->ports, 'status'));
        $this->assertSame(['Terisi' => 1, 'Kosong' => 1], $visit->portCounts());
        $this->assertSame('P1 Terisi, P2 Kosong', $visit->portSummary());

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->delete(route('odp.destroy-all', Station::query()->where('nama', 'Stasiun Bandung')->sole()));
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()
            ->assertSee('Status port saat evidence')->assertSee('PLG-001')->assertSee('ZTEG123');
    }

    public function test_odp_chosen_by_another_sales_cannot_be_picked_the_same_day(): void
    {
        $siti = User::factory()->role(Roles::SALES)->create(['username' => 'siti', 'name' => 'Siti', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung']);
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]])->assertSessionHas('status');

        $options = $this->actingAs($siti)->getJson('/absen/odp?stasiun[]=Stasiun%20Bandung')->assertOk();
        $this->assertSame(['Budi', null], $options->json('points.*.taken_by'));

        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id]], $siti)->assertSessionHas('error');
        $this->assertSame(0, Attendance::query()->where('username', 'siti')->count());
        $this->assertStringContainsString('ODP-A oleh Budi', session('error'));

        $this->clockIn(['odp_ids' => [$this->odps['ODP-B']->id]], $siti)->assertSessionHas('status');
        $this->actingAs($siti)->post('/absen/odp', ['odp_ids' => [$this->odps['ODP-A']->id]])->assertSessionHas('error');

        // Budi menghapus ODP-A dari daftarnya: ODP itu terbuka lagi untuk sales lain.
        $this->actingAs($this->sales)->delete('/absen/odp/'.$this->visit('ODP-A')->id);
        $this->actingAs($siti)->post('/absen/odp', ['odp_ids' => [$this->odps['ODP-A']->id]])->assertSessionHas('status');

        // Semua ODP berkoordinat di stasiun sudah dipilih orang lain: clock-in tetap bisa tanpa ODP.
        $rina = User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina', 'provinsi' => 'Jawa Barat']);
        $this->clockIn([], $rina)->assertSessionHas('status');

        // Besok semua ODP bebas lagi.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 08:30:00', 'Asia/Jakarta'));
        $tomorrow = $this->actingAs($siti)->getJson('/absen/odp?stasiun[]=Stasiun%20Bandung')->assertOk();
        $this->assertSame([null, null], $tomorrow->json('points.*.taken_by'));
    }

    public function test_odp_visit_history_lists_actual_visits_per_sales_per_day(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6');
        $this->evidence($this->visit('ODP-B'), '-6.91', '107.61');
        foreach (['HC', 'HC', 'HC', 'WO'] as $i => $hasil) {
            $this->actingAs($this->sales)->post("/absen/odp/{$this->visit('ODP-A')->id}/rumah", ['hasil' => $hasil, 'cid' => 'CID'.$i, 'lat' => '-6.9', 'lng' => '107.6'])->assertSessionHas('status');
        }
        $this->actingAs($this->sales)->post("/absen/odp/{$this->visit('ODP-B')->id}/rumah", [
            'hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Ibu Sari', 'no_hp' => '081234567890', 'alamat' => 'Jl. Melati 12', 'tanggal_kembali' => '2026-12-14', 'lat' => '-6.91', 'lng' => '107.61',
        ])->assertSessionHas('status');
        $this->clockOut()->assertSessionHas('status');

        $siti = User::factory()->role(Roles::SALES)->create(['username' => 'siti', 'name' => 'Siti', 'provinsi' => 'Jawa Barat']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:40:00', 'Asia/Jakarta'));
        $this->clockIn([], $siti);

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $response = $this->actingAs($admin)->get('/attendance/kunjungan-odp')->assertOk()
            ->assertSee('Histori Kunjungan ODP')->assertSee('ODP-A, ODP-B')->assertSee('Budi')->assertDontSee('Siti');
        $this->assertSame(1, $response->viewData('rows')->total());
        $this->assertSame(2, $response->viewData('rows')->first()->visits_count);
        $this->assertSame(['visits' => 2, 'sales' => 1, 'rumah' => 5, 'wo' => 1, 'hc' => 3, 'ditolak' => 1, 'prospek' => 1, 'skipped' => 0], $response->viewData('summary'));

        $this->actingAs($admin)->get('/attendance/kunjungan-odp?q=ODP-B')->assertSee('Budi');
        $this->assertSame(0, $this->actingAs($admin)->get('/attendance/kunjungan-odp?dari=2026-12-08')->viewData('rows')->total());
        $this->actingAs($this->sales)->get('/attendance/kunjungan-odp')->assertForbidden();
    }

    public function test_plan_versus_actual_map_lists_each_odp_with_its_sales(): void
    {
        $this->clockIn(['odp_ids' => [$this->odps['ODP-A']->id, $this->odps['ODP-B']->id]]);
        $this->evidence($this->visit('ODP-A'), '-6.9', '107.6');
        $siti = User::factory()->role(Roles::SALES)->create(['username' => 'siti', 'name' => 'Siti', 'provinsi' => 'Jawa Barat']);
        $this->clockIn(['stasiun_in' => ['Stasiun Gambir'], 'odp_ids' => [$this->odps['ODP-GBR']->id]], $siti);

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertSee(route('attendance.odp-map', ['date' => '2026-12-07']), false);
        Attendance::query()->where('username', 'siti')->update(['odp_skip_reason' => 'Hujan deras']);
        $stats = $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertSee('Kirim evidence')->assertSee('Tanpa rumah')->viewData('stats');
        $this->assertSame([1, 1], [$stats['evidence'], $stats['alasan']]);

        $response = $this->actingAs($admin)->get('/attendance/peta-odp?date=2026-12-07&sales=BUDI')->assertOk();
        $this->assertSame(['Budi', 'Siti'], $response->viewData('sales')->pluck('nama')->all());
        $this->assertSame(['plan' => 3, 'visited' => 1, 'extra' => 0, 'missed' => 2, 'unlocated' => 0, 'rumah' => 0, 'rumah_tanpa_lokasi' => 0], $response->viewData('stats'));
        $this->assertSame(
            ['ODP-A' => ['Budi', 'visited'], 'ODP-B' => ['Budi', 'missed'], 'ODP-GBR' => ['Siti', 'missed']],
            $response->viewData('points')->mapWithKeys(fn ($p) => [$p['kode'] => [$p['nama'], $p['cat']]])->sortKeys()->all(),
        );
        // Dibuka dari Detail ODP: sales langsung terpilih.
        $this->assertSame(Attendance::query()->where('username', 'budi')->value('id'), $response->viewData('selected'));

        $this->actingAs($admin)->get('/attendance/peta-odp?date=2026-12-06')->assertOk()->assertSee('Belum ada sales dengan rencana kunjungan ODP');
        $this->actingAs($this->sales)->get('/attendance/peta-odp')->assertForbidden();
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
