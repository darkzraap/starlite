<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\Station;
use App\Models\User;
use App\Support\Pagination;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColumnFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->role(Roles::ADMIN)->create();
    }

    public function test_query_filter_reaches_rows_beyond_the_first_page_and_keeps_itself_in_page_links(): void
    {
        foreach (range(1, Pagination::PER_PAGE + 5) as $i) {
            Station::query()->create(['nama' => sprintf('Stasiun %03d', $i), 'kota' => 'Bandung']);
        }
        Station::query()->create(['nama' => 'Zulu Ujung', 'kota' => 'Zeta']);

        $this->actingAs($this->admin)->get(route('stations.index'))->assertDontSee('Zulu Ujung');

        $this->actingAs($this->admin)->get(route('stations.index', ['f' => ['nama' => 'zulu']]))
            ->assertOk()->assertSee('Zulu Ujung')->assertDontSee('Stasiun 001');

        // Dua filter harus cocok bersamaan, dan tautan halaman membawa filternya.
        $this->actingAs($this->admin)->get(route('stations.index', ['f' => ['kota' => 'bandung']]))
            ->assertDontSee('Zulu Ujung')->assertSee('f%5Bkota%5D=bandung', false);
        $this->actingAs($this->admin)->get(route('stations.index', ['f' => ['nama' => 'zulu', 'kota' => 'bandung']]))
            ->assertSee('Tidak ada baris yang cocok dengan filter kolom');
    }

    public function test_status_and_date_filters_match_the_text_shown_in_the_cell(): void
    {
        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Telat']);
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina Tepat']);
        Attendance::query()->create(['legacy_id' => 'ABS-1', 'tanggal' => '2026-12-01', 'username' => 'budi', 'nama_sales' => 'Budi Telat', 'jam_in' => '09:30:00', 'status_in' => 'Late']);
        Attendance::query()->create(['legacy_id' => 'ABS-2', 'tanggal' => '2026-12-02', 'username' => 'rina', 'nama_sales' => 'Rina Tepat', 'jam_in' => '07:50:00', 'status_in' => 'On Time']);

        $this->actingAs($this->admin)->get(route('attendance.all', ['f' => ['status' => 'terlambat']]))
            ->assertOk()->assertSee('Budi Telat')->assertDontSee('Rina Tepat');

        $this->actingAs($this->admin)->get(route('attendance.all', ['f' => ['tanggal' => '02/12/2026']]))
            ->assertSee('Rina Tepat')->assertDontSee('Budi Telat');

        $this->actingAs($this->admin)->get(route('attendance.all', ['f' => ['status' => 'tidak ada label ini']]))
            ->assertDontSee('Budi Telat')->assertDontSee('Rina Tepat');
    }

    public function test_every_filtered_table_page_still_renders(): void
    {
        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi', 'pic' => 'Arya']);
        $filters = ['f' => ['sales' => 'budi', 'pic' => 'arya', 'status' => 'capai', 'data' => 'akun', 'mode' => 'tambah', 'oleh' => 'x', 'gaji' => '0', 'km' => '0']];

        $superAdmin = User::factory()->role(Roles::SUPER_ADMIN)->create();

        foreach (['gaji.index', 'pic-stats.index', 'rekap.index', 'import.index', 'izin.index', 'attendance.index', 'attendance.missing', 'manual.index', 'users.index', 'access.index', 'odp.index'] as $name) {
            $this->actingAs($superAdmin)->get(route($name, $filters))->assertOk();
        }
    }

    public function test_collection_filter_matches_translated_status_labels(): void
    {
        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi Menunggu', 'pic' => 'Arya']);
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'name' => 'Rina Disetujui', 'pic' => 'Arya']);
        LeaveRequest::query()->create(['legacy_id' => 'IZN-1', 'username' => 'budi', 'nama_sales' => 'Budi Menunggu', 'pic' => 'Arya', 'tanggal_izin' => ['2026-12-07'], 'jumlah_hari' => 1, 'status' => 'Pending']);
        LeaveRequest::query()->create(['legacy_id' => 'IZN-2', 'username' => 'rina', 'nama_sales' => 'Rina Disetujui', 'pic' => 'Arya', 'tanggal_izin' => ['2026-12-08'], 'jumlah_hari' => 1, 'status' => 'Approved']);

        $this->actingAs($this->admin)->get(route('izin.index', ['f' => ['status' => 'setuju']]))
            ->assertOk()->assertSee('Rina Disetujui')->assertDontSee('Budi Menunggu');

        $this->actingAs($this->admin)->get(route('izin.index', ['f' => ['tanggal' => '07/12/2026']]))
            ->assertSee('Budi Menunggu')->assertDontSee('Rina Disetujui');
    }
}
