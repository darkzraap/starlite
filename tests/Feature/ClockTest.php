<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Setting;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClockTest extends TestCase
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

    private function at(string $jakartaTime): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($jakartaTime, 'Asia/Jakarta'));
    }

    private function clockInPayload(array $extra = []): array
    {
        return [
            'stasiun_in' => ['Stasiun Bandung'], 'target_visit' => 6, 'target_closing_hc' => 3,
            'visit_kemana_in' => 'Pasar Baru', 'lat' => '-6.914744', 'lng' => '107.609810',
            'foto' => UploadedFile::fake()->image('selfie.jpg', 1200, 1600), ...$extra,
        ];
    }

    private function clockOutPayload(array $extra = []): array
    {
        return ['lat' => '-6.9', 'lng' => '107.6', 'foto' => UploadedFile::fake()->image('selfie.jpg', 900, 1200), ...$extra];
    }

    public function test_sales_home_redirects_to_clock_page(): void
    {
        $this->actingAs($this->sales)->get('/')->assertRedirect('/absen');
        $this->actingAs($this->sales)->get('/absen')->assertOk()->assertSee('Clock-in sekarang');
    }

    public function test_app_can_be_installed_from_the_sales_page(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['standalone', '/'], [$manifest['display'], $manifest['scope']]);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));

        $this->get('/login')->assertOk()->assertSee(asset('manifest.json'), false)->assertSee('Install aplikasi')->assertSee('beforeinstallprompt', false);
        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertSee(asset('manifest.json'), false)->assertSee('Install aplikasi')->assertSee('Pasang STARLITE di HP')
            ->assertSee('Izinkan akses lokasi');
    }

    public function test_total_hc_defaults_to_current_month_and_can_be_filtered(): void
    {
        $this->at('2026-12-07 10:00:00');
        foreach (['2026-11-30' => 7, '2026-12-01' => 2, '2026-12-02' => 3] as $date => $hc) {
            Attendance::query()->create(['legacy_id' => "HC-{$date}", 'tanggal' => $date, 'username' => 'budi', 'aktual_hc' => $hc]);
        }
        Attendance::query()->create(['legacy_id' => 'HC-lain', 'tanggal' => '2026-12-03', 'username' => 'rina', 'aktual_hc' => 90]);

        $this->actingAs($this->sales)->get('/absen')->assertOk()
            ->assertViewHas('month', '2026-12')->assertViewHas('monthHc', 5);
        $this->actingAs($this->sales)->get('/absen?bulan=2026-11')->assertViewHas('monthHc', 7);
        $this->actingAs($this->sales)->get('/absen?bulan=ngawur')->assertViewHas('month', '2026-12');
    }

    public function test_clock_in_on_time_stores_record_and_resized_photo(): void
    {
        $this->at('2026-12-07 08:55:10');
        $this->actingAs($this->sales)->post('/absen/in', $this->clockInPayload())->assertRedirect('/absen')->assertSessionHas('status');

        $a = Attendance::query()->sole();
        $this->assertSame(['2026-12-07', '08:55:10', 'On Time'], [$a->tanggal->toDateString(), $a->jam_in, $a->status_in]);
        $this->assertSame('ABS-20261207085510', $a->legacy_id);
        $this->assertSame('-6.914744, 107.60981', $a->koordinat_in);
        $this->assertSame($this->sales->id, $a->user_id);
        Storage::disk('local')->assertExists($a->foto_in);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($a->foto_in));
        $this->assertSame([960, 1280], [$w, $h]);
    }

    public function test_late_clock_in_and_duplicate_is_rejected(): void
    {
        $this->at('2026-12-07 09:00:01');
        $this->actingAs($this->sales)->post('/absen/in', $this->clockInPayload());
        $this->assertSame('Late', Attendance::query()->sole()->status_in);

        $this->actingAs($this->sales)->post('/absen/in', $this->clockInPayload())->assertSessionHas('error');
        $this->assertSame(1, Attendance::query()->count());
    }

    public function test_wita_sales_uses_local_time(): void
    {
        $this->sales->update(['provinsi' => 'Bali']);
        // 08:30 WIB = 09:30 WITA, jadi terlambat untuk sales di Bali.
        $this->at('2026-12-07 08:30:00');
        $this->actingAs($this->sales)->post('/absen/in', $this->clockInPayload());
        $this->assertSame(['09:30:00', 'Late'], [Attendance::query()->sole()->jam_in, Attendance::query()->sole()->status_in]);
    }

    public function test_clock_in_requires_location_and_photo(): void
    {
        $this->at('2026-12-07 08:00:00');
        $this->actingAs($this->sales)->post('/absen/in', $this->clockInPayload(['lat' => '', 'foto' => null]))
            ->assertSessionHasErrors(['lat', 'foto']);
    }

    public function test_clock_out_rules(): void
    {
        $this->at('2026-12-07 08:00:00');
        $this->actingAs($this->sales)->post('/absen/out', $this->clockOutPayload())->assertSessionHas('error', 'Kamu belum clock-in hari ini.');

        $this->actingAs($this->sales)->post('/absen/in', $this->clockInPayload());
        $a = Attendance::query()->sole();
        $this->assertSame('CONNECTED', GpsTrack::query()->sole()->status_koneksi); // rute dimulai saat clock-in

        $this->at('2026-12-07 17:59:00');
        $this->actingAs($this->sales)->post('/absen/out', $this->clockOutPayload())->assertSessionHas('error');

        $this->at('2026-12-07 18:05:00');
        $this->actingAs($this->sales)->post('/absen/out', $this->clockOutPayload(['lat' => '', 'foto' => null]))->assertSessionHasErrors(['lat', 'foto']);
        // WO, HC, dan pending tidak lagi diketik: angka yang dikirim diabaikan, aktual dihitung dari data rumah.
        $this->actingAs($this->sales)->post('/absen/out', $this->clockOutPayload(['aktual_wo' => 9, 'aktual_hc' => 9, 'pending_wo' => 3]))
            ->assertRedirect('/absen')->assertSessionHas('status');

        $a->refresh();
        $this->assertSame(['18:05:00', 'Completed', 0, 0, 0, null, 'Stasiun Bandung'], [$a->jam_out, $a->status_out, $a->aktual_wo, $a->aktual_hc, $a->aktual_ditolak, $a->pending_wo, $a->stasiun_out]);
        Storage::disk('local')->assertExists($a->foto_out);
        $this->assertSame('COMPLETED', GpsTrack::query()->sole()->status_koneksi);

        $this->actingAs($this->sales)->post('/absen/out', $this->clockOutPayload())->assertSessionHas('error', 'Kamu sudah clock-out hari ini.');
    }

    public function test_non_sales_cannot_open_clock_page(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->get('/absen')->assertForbidden();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }
}
