<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\Odp;
use App\Models\OdpHouse;
use App\Models\Setting;
use App\Models\Station;
use App\Models\User;
use App\Services\OdpHouseService;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class OdpHouseTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private Odp $odp;

    private int $cidCount = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        Setting::put(Setting::MAX_CLOCK_IN, '09:00');
        Setting::put(Setting::MIN_CLOCK_OUT, '18:00');
        $this->at('2026-12-07 08:30:00');

        $this->sales = User::factory()->role(Roles::SALES)->create([
            'username' => 'budi', 'name' => 'Budi', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung', 'pic' => 'Arya',
        ]);
        $station = Station::query()->create(['nama' => 'Stasiun Bandung', 'kota' => 'Bandung']);
        $this->odp = Odp::query()->create(['station_id' => $station->id, 'kode' => 'ODP-A', 'odc' => 'ODC-1', 'latitude' => -6.9, 'longitude' => 107.6]);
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

    private function clockIn(): AttendanceOdp
    {
        $this->actingAs($this->sales)->post('/absen/in', [
            'stasiun_in' => ['Stasiun Bandung'], 'target_visit' => 2, 'visit_kemana_in' => 'Dago', 'odp_ids' => [$this->odp->id],
            'lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertSessionHas('status');

        return AttendanceOdp::query()->sole();
    }

    private function sendEvidence(AttendanceOdp $visit): void
    {
        $this->actingAs($this->sales)->post("/absen/odp/{$visit->id}/evidence", [
            'lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('odp.jpg'),
        ])->assertSessionHas('status');
    }

    /** Lokasi GPS sales ikut terkirim, dan rumah WO/HC mendapat CID berurutan, kecuali data uji mengisinya sendiri. */
    private function addHouse(AttendanceOdp $visit, array $data, ?User $as = null): TestResponse
    {
        if (in_array($data['hasil'] ?? null, OdpHouse::WITH_CID, true) && ! array_key_exists('cid', $data)) {
            $data['cid'] = 'CID'.(++$this->cidCount);
        }

        return $this->actingAs($as ?? $this->sales)->post("/absen/odp/{$visit->id}/rumah", $data + ['lat' => '-6.9001', 'lng' => '107.6001', 'akurasi' => '8.4']);
    }

    private function prospect(array $extra = []): array
    {
        return ['hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Ibu Sari', 'no_hp' => '0812 3456 7890', 'alamat' => 'Jl. Melati 12', 'catatan' => 'Minta dihubungi awal bulan', 'tanggal_kembali' => '2026-12-14', ...$extra];
    }

    public function test_sales_sees_a_reminder_box_only_for_their_own_prospects_near_the_return_date(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        // Hari ini 7 Des 2026: batas pengingat 3 hari ke depan (10 Des) dan 7 hari ke belakang (30 Nov).
        $this->addHouse($visit, $this->prospect(['nama' => 'Bu Rina', 'tanggal_kembali' => '2026-12-07']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Pak Darto', 'tanggal_kembali' => '2026-12-10']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Bu Jauh', 'tanggal_kembali' => '2026-12-11']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Pak Lama']));
        $this->addHouse($visit, ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Sudah berlangganan']);
        $this->addHouse($visit, ['hasil' => 'HC']);
        OdpHouse::query()->create(['attendance_odp_id' => $visit->id, 'hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Bu Lewat', 'no_hp' => '0822222222', 'tanggal_kembali' => '2026-12-03']);
        OdpHouse::query()->create(['attendance_odp_id' => $visit->id, 'hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Pak Basi', 'no_hp' => '0833333333', 'tanggal_kembali' => '2026-11-29']);

        $page = $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertSee('Pengingat prospek')
            ->assertSee('Terlewat 4 hari')->assertSee('Hari ini')->assertSee('3 hari lagi')
            ->assertSee('https://wa.me/6281234567890', false)->assertSee('tel:081234567890', false);
        $this->assertSame(['Bu Lewat', 'Bu Rina', 'Pak Darto'], $page->viewData('reminders')->pluck('nama')->all());

        // Sales lain dan akun tanpa prospek tidak melihat kotaknya.
        $other = User::factory()->role(Roles::SALES)->create(['username' => 'sari', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung', 'pic' => 'Arya']);
        $this->actingAs($other)->get('/absen')->assertOk()->assertDontSee('Pengingat prospek')->assertDontSee('Bu Rina');
    }

    public function test_followed_up_prospects_leave_the_reminder_box_and_show_on_the_admin_page_with_their_note(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, $this->prospect(['nama' => 'Bu Rina', 'tanggal_kembali' => '2026-12-07']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Pak Darto', 'tanggal_kembali' => '2026-12-08']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Ibu Ani', 'tanggal_kembali' => '2026-12-09']));
        [$rina, $darto, $ani] = OdpHouse::query()->orderBy('id')->get()->all();

        // Dengan catatan, dan tanpa catatan (boleh kosong).
        $this->actingAs($this->sales)->post("/absen/rumah/{$rina->id}/follow-up", ['catatan' => 'Sudah ditelepon, minta dikunjungi Jumat'])
            ->assertSessionHas('status', 'Follow up Bu Rina tercatat. Prospek ini tidak muncul lagi di pengingat.');
        $this->actingAs($this->sales)->post("/absen/rumah/{$darto->id}/follow-up")->assertSessionHas('status');
        $this->assertSame('Sudah ditelepon, minta dikunjungi Jumat', $rina->fresh()->followup_note);
        $this->assertNotNull($darto->fresh()->followed_up_at);
        $this->assertNull($darto->fresh()->followup_note);

        $page = $this->actingAs($this->sales)->get('/absen')->assertOk()->assertSee('Pengingat prospek')->assertSee('fuDialog'.$ani->id, false);
        $this->assertSame(['Ibu Ani'], $page->viewData('reminders')->pluck('nama')->all());

        // Dikirim lagi (dari Riwayat Prospek): follow up terbaru menggantikan yang lama.
        $this->actingAs($this->sales)->post("/absen/rumah/{$rina->id}/follow-up", ['catatan' => 'Follow up kedua, sepakat Senin'])->assertSessionHas('status');
        $this->assertSame('Follow up kedua, sepakat Senin', $rina->fresh()->followup_note);
        $this->actingAs($this->sales)->post("/absen/rumah/{$rina->id}/follow-up", ['catatan' => 'Sudah ditelepon, minta dikunjungi Jumat'])->assertSessionHas('status');

        // Admin: status, waktu, dan catatan; filter belum dan sudah.
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/attendance/prospek-rumah')->assertOk()
            ->assertSee('Sudah di-follow up')->assertSee('Sudah ditelepon, minta dikunjungi Jumat')->assertSee('Tanpa catatan');
        $all = $this->actingAs($admin)->get('/attendance/prospek-rumah');
        $this->assertSame(['semua' => 3, 'belum' => 1, 'sudah' => 2], $all->viewData('followUpCounts'));
        $this->assertSame(['Ibu Ani'], $this->actingAs($admin)->get('/attendance/prospek-rumah?fu=belum')->viewData('rows')->pluck('nama')->all());
        $this->assertEqualsCanonicalizing(['Bu Rina', 'Pak Darto'], $this->actingAs($admin)->get('/attendance/prospek-rumah?fu=sudah')->viewData('rows')->pluck('nama')->all());

        // Tanggal visit kembali diganti: follow up yang baru, tanda lama dilepas dan pengingat muncul lagi.
        $this->actingAs($this->sales)->patch("/absen/rumah/{$rina->id}", $this->prospect(['nama' => 'Bu Rina', 'tanggal_kembali' => '2026-12-09']))->assertSessionHas('status');
        $this->assertNull($rina->fresh()->followed_up_at);
        $this->assertNull($rina->fresh()->followup_note);
    }

    public function test_sales_riwayat_prospek_lists_only_their_prospects_and_lets_them_follow_up_again(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, $this->prospect(['nama' => 'Bu Rina', 'tanggal_kembali' => '2026-12-20']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Pak Darto', 'tanggal_kembali' => '2026-12-08']));
        $this->addHouse($visit, ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Sudah berlangganan']);
        $this->addHouse($visit, ['hasil' => 'HC']);
        $darto = OdpHouse::query()->where('nama', 'Pak Darto')->sole();
        $this->actingAs($this->sales)->post("/absen/rumah/{$darto->id}/follow-up", ['catatan' => 'Sudah ditelepon'])->assertSessionHas('status');

        // Prospek di luar jendela pengingat (20 Des) dan yang sudah di-follow up tetap ada di riwayat; rumah selain prospek tidak.
        $page = $this->actingAs($this->sales)->get('/prospek')->assertOk()->assertSee('Riwayat prospek')->assertSee('Follow up lagi')->assertSee('Sudah ditelepon')->assertSee('Sudah follow up');
        $this->assertSame(['Bu Rina', 'Pak Darto'], $page->viewData('rows')->pluck('nama')->all());
        $this->assertSame(['semua' => 2, 'belum' => 1, 'sudah' => 1], $page->viewData('counts'));
        $this->assertSame(['Pak Darto'], $this->actingAs($this->sales)->get('/prospek?fu=sudah')->viewData('rows')->pluck('nama')->all());
        $this->assertSame(['Bu Rina'], $this->actingAs($this->sales)->get('/prospek?q=rina')->viewData('rows')->pluck('nama')->all());

        $other = User::factory()->role(Roles::SALES)->create(['username' => 'sari', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung', 'pic' => 'Arya']);
        $this->actingAs($other)->get('/prospek')->assertOk()->assertDontSee('Bu Rina')->assertSee('Belum ada prospek');
        $this->actingAs(User::factory()->role(Roles::ADMIN)->create())->get('/prospek')->assertForbidden();
    }

    public function test_only_the_owner_can_mark_a_prospect_and_only_prospects_can_be_marked(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, $this->prospect());
        $this->addHouse($visit, ['hasil' => 'HC']);
        [$prospect, $hc] = OdpHouse::query()->orderBy('id')->get()->all();

        $other = User::factory()->role(Roles::SALES)->create(['username' => 'sari', 'provinsi' => 'Jawa Barat', 'stasiun' => 'Stasiun Bandung', 'pic' => 'Arya']);
        $this->actingAs($other)->post("/absen/rumah/{$prospect->id}/follow-up")->assertSessionHas('error', 'Prospek ini dicatat oleh sales lain.');
        $this->actingAs($this->sales)->post("/absen/rumah/{$hc->id}/follow-up")->assertSessionHas('error');
        $this->actingAs($this->sales)->post("/absen/rumah/{$prospect->id}/follow-up", ['catatan' => str_repeat('a', 501)])->assertSessionHasErrors('catatan');
        $this->assertNull($prospect->fresh()->followed_up_at);
        $this->assertNull($hc->fresh()->followed_up_at);

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->post("/absen/rumah/{$prospect->id}/follow-up")->assertForbidden();
    }

    /** @return array{0: ?int, 1: ?int, 2: ?int} WO, HC, ditolak di absensi */
    private function totals(): array
    {
        $a = Attendance::query()->sole();

        return [$a->aktual_wo, $a->aktual_hc, $a->aktual_ditolak];
    }

    public function test_houses_are_numbered_per_odp_and_keep_the_actual_totals_in_sync(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);

        $this->addHouse($visit, ['hasil' => 'HC'])->assertSessionHas('status', 'Rumah 1 di ODP-A tersimpan: HC.');
        $this->addHouse($visit, ['hasil' => 'WO']);
        $this->addHouse($visit, $this->prospect())->assertSessionHas('status', 'Rumah 3 di ODP-A tersimpan: Ditolak · Prospek.');
        // Isian yang bukan milik jenis penolakan ini tidak disimpan.
        $this->addHouse($visit, ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Sudah pakai provider lain', 'nama' => 'Pak Joko']);
        $this->assertSame([1, 1, 2], $this->totals());

        $refused = OdpHouse::query()->where('tolak', 'Tidak berminat')->sole();
        $this->assertSame(['Sudah pakai provider lain', null], [$refused->alasan, $refused->nama]);

        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertSee('4 rumah')->assertSee('Rumah 5 · ODP-A')->assertSee('Ibu Sari · 0812 3456 7890')->assertSee('Prospek · kembali 14 Des');

        [$hc, $wo] = OdpHouse::query()->orderBy('id')->take(2)->get();
        $this->actingAs($this->sales)->patch("/absen/rumah/{$hc->id}", ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Tidak ada yang di rumah'])
            ->assertSessionHas('status', 'Rumah 1 di ODP-A diubah: Ditolak · Tidak berminat.');
        $this->actingAs($this->sales)->delete("/absen/rumah/{$wo->id}")
            ->assertSessionHas('status', 'Rumah 2 di ODP-A dihapus. Nomor rumah setelahnya ikut bergeser.');

        $this->assertSame([0, 0, 3], $this->totals());
        $this->assertSame(2, OdpHouseService::number(OdpHouse::query()->where('tolak', 'Prospek')->sole()));
    }

    public function test_wo_and_hc_houses_need_a_cid_that_shows_on_the_daily_page_and_its_details(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);

        $this->addHouse($visit, ['hasil' => 'HC', 'cid' => ''])->assertSessionHas('error', 'Isi CID pelanggan untuk rumah WO atau HC.');
        $this->addHouse($visit, ['hasil' => 'WO', 'cid' => '123 456'])->assertSessionHas('error');
        $this->addHouse($visit, ['hasil' => 'HC', 'cid' => ' sc-1234567 '])->assertSessionHas('status');
        $this->addHouse($visit, ['hasil' => 'WO', 'cid' => 'SC-1234567'])->assertSessionHas('error', 'CID SC-1234567 sudah dicatat di Rumah 1 ODP-A.');
        $this->addHouse($visit, ['hasil' => 'WO', 'cid' => '1188776655'])->assertSessionHas('status');
        // CID hanya disimpan untuk WO dan HC.
        $this->addHouse($visit, $this->prospect(['cid' => '999']))->assertSessionHas('status');

        [$hc, $wo, $prospect] = OdpHouse::query()->orderBy('id')->get();
        $this->assertSame(['SC-1234567', '1188776655', null], [$hc->cid, $wo->cid, $prospect->cid]);
        $this->assertSame('SC-1234567, 1188776655', Attendance::query()->sole()->cid_list);

        // Menyimpan ulang rumah dengan CID-nya sendiri boleh; berubah jadi Ditolak menghapus CID-nya.
        $this->actingAs($this->sales)->patch("/absen/rumah/{$hc->id}", ['hasil' => 'WO', 'cid' => 'SC-1234567'])->assertSessionHas('status');
        $this->actingAs($this->sales)->patch("/absen/rumah/{$wo->id}", ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Batal pasang'])->assertSessionHas('status');
        $this->assertNull($wo->fresh()->cid);
        $this->assertSame('SC-1234567', Attendance::query()->sole()->cid_list);

        $this->actingAs($this->sales)->get('/absen')->assertOk()->assertSee('SC-1234567');

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $today = Attendance::query()->sole();
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()->assertSee('CID pelanggan')->assertSee('SC-1234567');
        $this->actingAs($admin)->get('/attendance?date=2026-12-07&f[cid]=1234567')->assertOk()->assertSee('SC-1234567');
        $this->actingAs($admin)->get('/attendance?date=2026-12-07&f[cid]=000000')->assertOk()->assertDontSee('SC-1234567');
        $this->actingAs($admin)->get(route('attendance.summary', $today))->assertOk()->assertSee('WO &amp; HC', false)->assertSee('SC-1234567');
    }

    public function test_houses_need_evidence_valid_details_and_the_owner(): void
    {
        $visit = $this->clockIn();
        $this->addHouse($visit, ['hasil' => 'HC'])->assertSessionHas('error', 'Kirim evidence ODP-A dulu, baru catat rumah yang dikunjungi di sekitarnya.');

        $this->sendEvidence($visit);
        $this->addHouse($visit, ['hasil' => 'Ditolak'])->assertSessionHas('error', 'Pilih jenis penolakan: Tidak berminat atau Prospek.');
        $this->addHouse($visit, $this->prospect(['no_hp' => '']))->assertSessionHas('error');
        $this->addHouse($visit, $this->prospect(['no_hp' => 'nomor saya']))
            ->assertSessionHas('error', 'No HP hanya boleh berisi angka, spasi, tanda hubung, dan + di depan.');
        $this->addHouse($visit, ['hasil' => 'Pending'])->assertSessionHas('error');

        $siti = User::factory()->role(Roles::SALES)->create(['username' => 'siti', 'provinsi' => 'Jawa Barat']);
        $this->addHouse($visit, ['hasil' => 'HC'], $siti)->assertNotFound();
        $this->assertSame(0, OdpHouse::query()->count());

        // ODP yang sudah punya data rumah tidak bisa dihapus, dan alasan tidak ada rumah tidak lagi diterima.
        $this->addHouse($visit, ['hasil' => 'HC'])->assertSessionHas('status');
        $this->actingAs($this->sales)->delete("/absen/odp/{$visit->id}")->assertSessionHas('error');
        $this->assertNull($visit->fresh()->removed_at);
        $this->actingAs($this->sales)->post('/absen/odp/alasan', ['alasan' => 'Hujan deras seharian di lokasi'])
            ->assertSessionHas('error', 'Sudah ada rumah tercatat hari ini, jadi alasan tidak ada rumah tidak diperlukan.');
    }

    public function test_each_new_house_saves_the_sales_location_and_appears_on_the_daily_map(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);

        $this->addHouse($visit, ['hasil' => 'HC', 'lat' => '', 'lng' => ''])
            ->assertSessionHas('error', 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi, lalu simpan lagi.');
        $this->addHouse($visit, ['hasil' => 'HC', 'lat' => '120', 'lng' => '107.6'])->assertSessionHas('error');
        $this->assertSame(0, OdpHouse::query()->count());

        $this->addHouse($visit, ['hasil' => 'HC'])->assertSessionHas('status');
        $this->addHouse($visit, $this->prospect(['lat' => '-6.9010', 'lng' => '107.6010', 'akurasi' => '']));
        [$first, $second] = OdpHouse::query()->orderBy('id')->get();
        $this->assertSame([-6.9001, 107.6001, 8, 16], [$first->lat, $first->lng, $first->akurasi_m, $first->jarak_m]);
        $this->assertNull($second->akurasi_m);

        // Mengubah hasil tidak memindahkan titik rumah.
        $this->actingAs($this->sales)->patch("/absen/rumah/{$first->id}", ['hasil' => 'WO', 'cid' => 'CID9', 'lat' => '-7.5', 'lng' => '110.0'])->assertSessionHas('status');
        $this->assertSame([-6.9001, 107.6001], [$first->fresh()->lat, $first->fresh()->lng]);

        // Rumah dari sebelum fitur lokasi tidak punya titik dan dihitung terpisah.
        OdpHouse::query()->create(['attendance_odp_id' => $visit->id, 'hasil' => 'HC']);

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $map = $this->actingAs($admin)->get('/attendance/peta-odp?date=2026-12-07')->assertOk()
            ->assertSee('1 rumah dicatat sebelum ada lokasi GPS');
        $this->assertSame(
            [[1, 'Budi', 'WO', -6.9001], [2, 'Budi', 'Ditolak', -6.901]],
            $map->viewData('houses')->map(fn (array $h) => [$h['no'], $h['nama'], $h['hasil'], $h['lat']])->all(),
        );
        $this->assertSame([3, 1], [$map->viewData('stats')['rumah'], $map->viewData('stats')['rumah_tanpa_lokasi']]);
        // Garis di peta ditarik dari titik ODP ke tiap rumah.
        $this->assertSame([[-6.9, 107.6]], $map->viewData('houses')->map(fn (array $h) => [$h['odp_lat'], $h['odp_lng']])->unique()->values()->all());
    }

    public function test_prospect_page_lists_only_prospect_houses_with_their_details(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, ['hasil' => 'HC']);
        $this->addHouse($visit, ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Sudah pakai provider lain']);
        $this->addHouse($visit, $this->prospect());
        $this->addHouse($visit, $this->prospect(['nama' => 'Pak Darto', 'no_hp' => '+62 813-1111-2222', 'alamat' => 'Jl. Kenanga 3', 'catatan' => '']));

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $page = $this->actingAs($admin)->get('/attendance/prospek-rumah')->assertOk()
            ->assertSee('Histori ODP &amp; Rumah', false)->assertSee('Prospek Rumah')
            ->assertSee('Ibu Sari')->assertSee('Jl. Melati 12')->assertSee('Minta dihubungi awal bulan')->assertSee('https://wa.me/6281234567890')
            ->assertSee('https://wa.me/6281311112222')->assertSee('ODP-A')->assertSee('Budi')
            ->assertDontSee('Sudah pakai provider lain');
        $this->assertSame([4, 3], $page->viewData('rows')->map(fn (OdpHouse $h) => (int) $h->nomor)->all());
        $this->assertSame(['prospek' => 2, 'sales' => 1, 'odp' => 1, 'berlokasi' => 2], $page->viewData('summary'));

        $this->assertSame(['Pak Darto'], $this->actingAs($admin)->get('/attendance/prospek-rumah?q=Kenanga')->viewData('rows')->pluck('nama')->all());
        $this->assertSame(['Ibu Sari'], $this->actingAs($admin)->get('/attendance/prospek-rumah?f[no_hp]=0812')->viewData('rows')->pluck('nama')->all());
        $this->assertSame(0, $this->actingAs($admin)->get('/attendance/prospek-rumah?dari=2026-12-08')->viewData('rows')->total());
        $this->actingAs($this->sales)->get('/attendance/prospek-rumah')->assertForbidden();
    }

    public function test_prospects_need_a_revisit_date_and_the_nearest_revisit_is_listed_first(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);

        $this->addHouse($visit, $this->prospect(['tanggal_kembali' => '']))->assertSessionHas('error', 'Isi tanggal visit kembali untuk prospek ini.');
        $this->addHouse($visit, $this->prospect(['tanggal_kembali' => '2026-12-06']))->assertSessionHas('error', 'Tanggal visit kembali tidak boleh sebelum hari kunjungan ini.');
        $this->addHouse($visit, $this->prospect(['tanggal_kembali' => '2028-01-01']))->assertSessionHas('error');
        // Hasil selain prospek tidak menyimpan tanggal visit kembali.
        $this->addHouse($visit, ['hasil' => 'HC', 'tanggal_kembali' => '2026-12-20'])->assertSessionHas('status');
        $this->assertNull(OdpHouse::query()->sole()->tanggal_kembali);

        $this->addHouse($visit, $this->prospect(['tanggal_kembali' => '2026-12-20']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Pak Darto', 'tanggal_kembali' => '2026-12-09']));
        $this->addHouse($visit, $this->prospect(['nama' => 'Bu Rina', 'tanggal_kembali' => '2026-12-07']));
        // Data lama: belum ada tanggal visit kembali, atau tanggalnya sudah lewat.
        OdpHouse::query()->create(['attendance_odp_id' => $visit->id, 'hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Pak Lama', 'no_hp' => '0811111111']);
        OdpHouse::query()->create(['attendance_odp_id' => $visit->id, 'hasil' => 'Ditolak', 'tolak' => 'Prospek', 'nama' => 'Bu Lewat', 'no_hp' => '0822222222', 'tanggal_kembali' => '2026-12-01']);

        $darto = OdpHouse::query()->where('nama', 'Pak Darto')->sole();
        $this->actingAs($this->sales)->patch("/absen/rumah/{$darto->id}", $this->prospect(['nama' => 'Pak Darto', 'tanggal_kembali' => '2026-12-10']))->assertSessionHas('status');
        $this->assertSame('2026-12-10', $darto->fresh()->tanggal_kembali->toDateString());
        $this->actingAs($this->sales)->get('/absen')->assertSee('Prospek · kembali 20 Des');

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $page = $this->actingAs($admin)->get('/attendance/prospek-rumah')->assertOk()
            ->assertSee('Visit kembali terdekat: Senin, 07 Des 2026')->assertSee('Bu Rina (Budi)')->assertSee('Terlewat 6 hari');
        $this->assertSame(['Bu Rina', 'Pak Darto', 'Ibu Sari', 'Bu Lewat', 'Pak Lama'], $page->viewData('rows')->pluck('nama')->all());
        $this->assertSame(['semua' => 5, 'hari-ini' => 1, 'minggu' => 2, 'terlewat' => 1, 'tanpa' => 1], $page->viewData('scheduleCounts'));
        $this->assertSame(['Bu Lewat'], $this->actingAs($admin)->get('/attendance/prospek-rumah?jadwal=terlewat')->viewData('rows')->pluck('nama')->all());
        $this->assertSame(['Bu Rina', 'Pak Darto'], $this->actingAs($admin)->get('/attendance/prospek-rumah?jadwal=minggu')->viewData('rows')->pluck('nama')->all());
    }

    public function test_daily_detail_popup_shows_the_day_and_the_month_and_all_time_totals_of_one_sales(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, ['hasil' => 'HC']);
        $this->addHouse($visit, ['hasil' => 'Ditolak', 'tolak' => 'Tidak berminat', 'alasan' => 'Sudah pakai provider lain']);
        $this->addHouse($visit, $this->prospect());
        Attendance::query()->create([
            'legacy_id' => 'ABS-NOV-20', 'tanggal' => '2026-11-20', 'username' => 'budi', 'nama_sales' => 'Budi', 'provinsi' => 'Jawa Barat',
            'jam_in' => '08:10:00', 'status_in' => 'On Time', 'jam_out' => '18:05:00', 'aktual_hc' => 4, 'target_closing_hc' => 5,
        ]);
        $today = Attendance::query()->whereDate('tanggal', '2026-12-07')->sole();
        $url = route('attendance.summary', $today);

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()->assertSee($url, false);
        $popup = $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('Hari ini')->assertSee('PIC Arya')->assertSee('Ibu Sari')->assertSee('https://wa.me/6281234567890')
            ->assertSee('Rumah 3')->assertSee('Sudah pakai provider lain')->assertSee('Ringkasan sales');
        $this->assertSame([1, 1, 1, 3], [$popup->viewData('month')['hadir'], $popup->viewData('month')['hc'], $popup->viewData('month')['prospek'], $popup->viewData('month')['rumah']]);
        $this->assertSame([2, 5, 1], [$popup->viewData('all')['hadir'], $popup->viewData('all')['hc'], $popup->viewData('all')['prospek']]);

        // PIC lain tidak bisa membuka sales yang bukan bawahannya, sales tidak bisa membuka sama sekali.
        $otherPic = User::factory()->role(Roles::PIC)->create(['name' => 'Rudi']);
        $this->actingAs($otherPic)->get($url)->assertNotFound();
        $this->actingAs($this->sales)->get($url)->assertForbidden();
    }

    public function test_clock_out_takes_the_totals_from_the_houses_and_closes_them(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, ['hasil' => 'HC']);
        $this->addHouse($visit, ['hasil' => 'HC']);
        $this->addHouse($visit, $this->prospect());

        $this->at('2026-12-07 18:30:00');
        $this->actingAs($this->sales)->post('/absen/out', [
            'aktual_hc' => 9, 'lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertSessionHas('status');

        $a = Attendance::query()->sole();
        $this->assertSame(['Completed', 0, 2, 1, 'Stasiun Bandung'], [$a->status_out, $a->aktual_wo, $a->aktual_hc, $a->aktual_ditolak, $a->stasiun_out]);
        $this->addHouse($visit, ['hasil' => 'WO'])->assertSessionHas('error', 'Kamu sudah clock-out, kunjungan ODP hari ini tidak bisa diubah lagi.');

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/attendance?date=2026-12-07')->assertOk()
            ->assertSee('Ditolak')->assertSee('1 prospek')->assertSee('Rumah dikunjungi')->assertSee('Ibu Sari');

        $export = $this->actingAs($admin)->get('/attendance/export?date=2026-12-07')->assertOk();
        $zip = new ZipArchive;
        $zip->open($export->baseResponse->getFile()->getPathname());
        $houses = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();
        $this->assertStringContainsString('Ibu Sari', $houses);
        $this->assertStringContainsString('0812 3456 7890', $houses);
        $this->assertStringContainsString('Minta dihubungi awal bulan', $houses);
        $this->assertStringContainsString('CID2', $houses);
    }

    public function test_admin_manual_clock_out_keeps_the_house_totals(): void
    {
        $visit = $this->clockIn();
        $this->sendEvidence($visit);
        $this->addHouse($visit, ['hasil' => 'HC']);
        $this->addHouse($visit, $this->prospect());

        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->post('/attendance/manual', [
            'type' => 'OUT', 'user_id' => $this->sales->id, 'tanggal' => '2026-12-07', 'jam' => '18:10', 'alasan' => 'HP rusak', 'aktual_wo' => 9, 'aktual_hc' => 9, 'cid' => 'C-77
cid1',
        ])->assertSessionHas('status');

        $this->assertSame([0, 1, 1], $this->totals());
        // CID rumah HC tetap ada, CID tambahan dari Admin ikut, dan yang sama tidak dicatat dua kali.
        $this->assertSame('CID1, C-77', Attendance::query()->sole()->cid_list);
    }
}
