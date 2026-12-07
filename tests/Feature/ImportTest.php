<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\ImportRun;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->role(Roles::ADMIN)->create(['username' => 'admin']);
    }

    /** Unggah CSV dan kembalikan token pratinjau. */
    private function upload(string $target, string $csv, string $mode = 'upsert', string $name = 'data.csv'): string
    {
        $response = $this->actingAs($this->admin)->post('/import', [
            'target' => $target,
            'mode' => $mode,
            'file' => UploadedFile::fake()->createWithContent($name, $csv),
        ]);
        $response->assertRedirect();

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    public function test_users_import_previews_then_saves_with_roles_and_hashed_passwords(): void
    {
        $csv = "\u{FEFF}ID_User,Username,Password,Role,Nama_Sales,Status,Provinsi,Stasiun,PIC,Tanggal_Masuk\n"
            ."USR-001,budi,'123456,Sales,Budi Santoso,Inhouse,Jawa Barat,Stasiun Bandung,Arya,'2026-11-03\n"
            ."USR-002,arya,pic123,pic,Arya,Inhouse,Jawa Barat,-,Arya,\n"
            ."USR-003,salah,abc,Manager,Orang Salah,Inhouse,,,,\n"
            ."USR-004,budi,xyz,Sales,Budi Dobel,Inhouse,,,,\n";

        $token = $this->upload('users', $csv);

        $this->get("/import/{$token}")
            ->assertOk()
            ->assertSee('Role &quot;Manager&quot; tidak dikenal', false)
            ->assertSee('Duplikat dengan baris 2')
            ->assertSee('Impor 2 baris');
        $this->assertSame(1, User::query()->count(), 'pratinjau tidak boleh menyimpan data');

        $this->post("/import/{$token}")->assertRedirect('/import?target=users');

        $budi = User::query()->where('username', 'budi')->firstOrFail();
        $this->assertTrue($budi->hasRole(Roles::SALES));
        $this->assertTrue(Hash::check('123456', $budi->password));
        $this->assertSame('2026-11-03', $budi->tanggal_masuk->format('Y-m-d'));
        $this->assertTrue(User::query()->where('username', 'arya')->firstOrFail()->hasRole(Roles::PIC));

        $run = ImportRun::query()->sole();
        $this->assertSame([4, 2, 0, 2], [$run->total_rows, $run->created_rows, $run->updated_rows, $run->failed_rows]);
        Storage::disk('local')->assertMissing("imports/{$token}.csv");
    }

    public function test_reimport_updates_instead_of_duplicating_and_keeps_password_when_blank(): void
    {
        $this->post('/import/'.$this->upload('users', "ID_User,Username,Password,Role,Nama_Sales\nUSR-001,budi,lama123,Sales,Budi\n"));
        $this->post('/import/'.$this->upload('users', "ID_User,Username,Password,Role,Nama_Sales\nUSR-001,budi,,Sales,Budi Baru\n"));

        $budi = User::query()->where('legacy_id', 'USR-001')->sole();
        $this->assertSame('Budi Baru', $budi->name);
        $this->assertTrue(Hash::check('lama123', $budi->password));
    }

    public function test_insert_only_mode_skips_existing_rows(): void
    {
        Station::query()->create(['legacy_id' => 'STN-001', 'kota' => 'Bandung', 'nama' => 'Stasiun Bandung']);

        $token = $this->upload('stations', "ID_Stasiun;Kota;Nama_Stasiun\nSTN-001;Bandung Kota;Stasiun Bandung\nSTN-002;Jakarta;Stasiun Gambir\n", 'insert-only');
        $this->get("/import/{$token}")->assertOk()->assertSee('pemisah titik koma');
        $this->post("/import/{$token}");

        $this->assertSame('Bandung', Station::query()->where('legacy_id', 'STN-001')->value('kota'));
        $this->assertSame(2, Station::query()->count());
        $this->assertSame(1, ImportRun::query()->sole()->skipped_rows);
    }

    public function test_attendance_import_links_users_and_parses_values(): void
    {
        $budi = User::factory()->create(['username' => 'budi']);
        $header = 'ID_Absen,Tanggal,Username,Nama_Sales,Status_Sales,Provinsi,Stasiun,Jam_In,Status_In,Koordinat_In,Maps_In,Foto_In,'
            .'Jam_Out,Status_Out,Koordinat_Out,Maps_Out,Foto_Out,Stasiun_In,Target_Visit,Visit_Kemana_In,Target_Closing_HC,'
            .'Stasiun_Out,Visit_Kemana_Out,Aktual_WO,Aktual_HC,Pending_WO,CID_List';
        $csv = $header."\n"
            ."ABS-1,03/11/2026,BUDI,Budi,Inhouse,Jawa Barat,Stasiun Bandung,8:05,On Time,\"-6.9, 107.6\",https://maps,https://drive,17:30:00,Completed,,,,\"Bandung, Cimahi\",5,Pasar,3,,,2,1,0,\"C1, C2\"\n"
            ."ABS-2,2026-11-04,hilang,Hilang,,,,09:15,Late,,,,,,,,,,,,,,,,,,\n"
            ."ABS-3,2026-13-40,budi,,,,,,,,,,,,,,,,abc,,,,,,,,\n";

        $token = $this->upload('attendances', $csv);
        $this->get("/import/{$token}?show=error")->assertOk()->assertSee('Tanggal: tanggal')->assertSee('Target_Visit: angka');
        $this->get("/import/{$token}?show=warning")->assertOk()->assertSee('Akun &quot;hilang&quot; belum ada', false);
        $this->post("/import/{$token}");

        $first = Attendance::query()->where('legacy_id', 'ABS-1')->sole();
        $this->assertSame($budi->id, $first->user_id);
        $this->assertSame('2026-11-03', $first->tanggal->format('Y-m-d'));
        $this->assertSame('08:05:00', $first->jam_in);
        $this->assertSame('-6.9, 107.6', $first->koordinat_in);
        $this->assertSame(5, $first->target_visit);
        $this->assertSame('C1, C2', $first->cid_list);
        $this->assertNull(Attendance::query()->where('legacy_id', 'ABS-2')->value('user_id'));
        $this->assertSame(2, Attendance::query()->count());
    }

    public function test_gps_settings_and_leave_imports(): void
    {
        $this->post('/import/'.$this->upload('gps-tracks',
            "ID_Absen,Tanggal,Username,Nama_Sales,Status_Koneksi,Last_Sync,Total_Titik,Total_Jarak_KM,Waypoints_JSON\n"
            ."ABS-1,2026-11-03,budi,Budi,CONNECTED,2026-11-03 10:00:00,,\"1,25\",\"[{\"\"lat\"\":-6.9,\"\"lng\"\":107.6}]\"\n"
            ."ABS-2,2026-11-03,budi,Budi,CONNECTED,,,,{bukan json\n"));
        $track = GpsTrack::query()->sole();
        $this->assertSame(1, $track->total_titik);
        $this->assertSame('1.250', $track->total_jarak_km);
        $this->assertSame(-6.9, $track->waypoints[0]['lat']);

        $this->post('/import/'.$this->upload('settings', "Key,Value,Updated_At\nMAX_CLOCK_IN,'8:30,\nMIN_CLOCK_OUT,17:00:00,\n"));
        $this->assertSame('08:30', Setting::value(Setting::MAX_CLOCK_IN));
        $this->assertSame('17:00', Setting::value(Setting::MIN_CLOCK_OUT));

        $this->post('/import/'.$this->upload('leave-requests',
            "ID_Izin,Diajukan_Pada,Username,Nama_Sales,PIC,Stasiun,Provinsi,Tanggal_Izin,Jumlah_Hari,Jenis_Izin,Keterangan,Status\n"
            ."IZN-1,'2026-11-01 08:00:00,budi,Budi,Arya,,,\"2026-11-05, 2026-11-04\",3,Sakit,Demam,approved\n"));
        $izin = LeaveRequest::query()->sole();
        $this->assertSame(['2026-11-04', '2026-11-05'], $izin->tanggal_izin);
        $this->assertSame(2, $izin->jumlah_hari);
        $this->assertSame('Approved', $izin->status);
    }

    public function test_missing_required_column_blocks_import(): void
    {
        $token = $this->upload('attendances', "ID_Absen,Username\nABS-1,budi\n");

        $this->get("/import/{$token}")->assertOk()->assertSee('Kolom wajib tidak ditemukan')->assertDontSee('Impor 1 baris');
        $this->post("/import/{$token}")->assertSessionHas('error');
        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_history_lists_odp_imports_that_are_not_in_the_target_picker(): void
    {
        ImportRun::query()->create([
            'user_id' => $this->admin->id, 'target' => 'odp', 'filename' => 'template-odp.xlsx', 'mode' => 'upsert',
            'total_rows' => 8, 'created_rows' => 8, 'updated_rows' => 0, 'skipped_rows' => 0, 'failed_rows' => 0,
        ]);

        $this->actingAs($this->admin)->get('/import')->assertOk()->assertSee('ODP Track')->assertSee('template-odp.xlsx');
    }

    public function test_template_download_and_cancel(): void
    {
        $response = $this->actingAs($this->admin)->get('/import/template/users');
        $response->assertOk();
        $this->assertStringStartsWith('ID_User,Username,Password,Role,Nama_Sales', $response->streamedContent());

        $token = $this->upload('stations', "Kota,Nama_Stasiun\nBandung,Stasiun Bandung\n");
        $this->delete("/import/{$token}")->assertRedirect();
        Storage::disk('local')->assertMissing("imports/{$token}.csv");
        $this->get("/import/{$token}")->assertRedirect('/import');
    }

    public function test_rejects_files_that_are_not_csv_or_excel(): void
    {
        $this->actingAs($this->admin)->post('/import', [
            'target' => 'users', 'mode' => 'upsert',
            'file' => UploadedFile::fake()->create('data.pdf', 10),
        ])->assertSessionHasErrors('file');

        $location = $this->post('/import', [
            'target' => 'users', 'mode' => 'upsert',
            'file' => UploadedFile::fake()->createWithContent('data.xlsx', 'bukan excel'),
        ])->headers->get('Location');
        $this->get($location)->assertRedirect('/import?target=users')->assertSessionHas('error');
    }
}
