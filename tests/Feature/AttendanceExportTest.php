<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class AttendanceExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);

        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Telat', 'pic' => 'Arya']);
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina Tepat', 'pic' => 'Sinta']);
        User::factory()->role(Roles::SALES)->create(['username' => 'tono', 'name' => 'Tono Absen', 'pic' => 'Arya']);

        $budi = Attendance::query()->create([
            'legacy_id' => 'ABS-1', 'tanggal' => '2026-12-07', 'username' => 'budi', 'nama_sales' => 'Budi Telat',
            'jam_in' => '09:30:00', 'status_in' => 'Late', 'jam_out' => '18:10:00', 'aktual_hc' => 2, 'cid_list' => 'C-77',
        ]);
        $budi->odpVisits()->create(['kode' => 'ODP-ZX-1', 'planned' => true, 'evidence_at' => now(), 'jarak_m' => 12]);
        Attendance::query()->create([
            'legacy_id' => 'ABS-2', 'tanggal' => '2026-12-07', 'username' => 'rina', 'nama_sales' => 'Rina Tepat',
            'jam_in' => '07:50:00', 'status_in' => 'On Time', 'aktual_hc' => 1,
        ]);
    }

    /** Semua teks di workbook, per nama file sheet. */
    private function sheets(TestResponse $response): array
    {
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        for ($i = 1; ($xml = $zip->getFromName("xl/worksheets/sheet{$i}.xml")) !== false; $i++) {
            $sheets[$i] = $xml;
        }
        $zip->close();

        return $sheets;
    }

    public function test_export_contains_attendance_odp_visits_missing_sales_and_summary(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $response = $this->actingAs($admin)->get(route('attendance.export', ['date' => '2026-12-07']))->assertOk();
        $this->assertStringContainsString('attendance-harian-2026-12-07', $response->headers->get('content-disposition'));

        [1 => $absensi, 2 => $odp, 3 => $houses, 4 => $missing, 5 => $summary] = $this->sheets($response);
        $this->assertStringContainsString('Budi Telat', $absensi);
        $this->assertStringContainsString('Rina Tepat', $absensi);
        $this->assertStringContainsString('Jam clock-in', $absensi);
        $this->assertStringContainsString('Terlambat', $absensi);
        $this->assertStringContainsString('C-77', $absensi);
        $this->assertStringContainsString('ODP-ZX-1', $odp);
        $this->assertStringContainsString('Dikunjungi', $odp);
        $this->assertStringContainsString('Alasan tidak berminat', $houses);
        $this->assertStringContainsString('Tono Absen', $missing);
        $this->assertStringContainsString('Arya', $summary);
    }

    public function test_export_follows_the_status_and_column_filters_on_screen(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $late = $this->sheets($this->actingAs($admin)->get(route('attendance.export', ['date' => '2026-12-07', 'status' => 'telat'])));
        $this->assertStringContainsString('Budi Telat', $late[1]);
        $this->assertStringNotContainsString('Rina Tepat', $late[1]);

        $filtered = $this->sheets($this->actingAs($admin)->get(route('attendance.export', ['date' => '2026-12-07', 'f' => ['sales' => 'rina']])));
        $this->assertStringContainsString('Rina Tepat', $filtered[1]);
        $this->assertStringNotContainsString('Budi Telat', $filtered[1]);
        $this->assertStringContainsString('Filter kolom sales: rina', $filtered[5]);
    }

    public function test_pic_only_exports_their_own_sales(): void
    {
        $pic = User::factory()->role(Roles::PIC)->create(['name' => 'Sinta', 'pic' => 'Sinta']);

        $sheets = $this->sheets($this->actingAs($pic)->get(route('attendance.export', ['date' => '2026-12-07']))->assertOk());

        $this->assertStringContainsString('Rina Tepat', $sheets[1]);
        $this->assertStringNotContainsString('Budi Telat', $sheets[1]);
    }

    public function test_sales_cannot_export(): void
    {
        $sales = User::query()->where('username', 'budi')->sole();

        $this->actingAs($sales)->get(route('attendance.export'))->assertForbidden();
    }
}
