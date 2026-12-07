<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use App\Support\Pagination;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->role(Roles::ADMIN)->create();
        User::factory()->count(45)->role(Roles::SALES)->create();
    }

    public function test_tables_show_forty_rows_while_summaries_cover_everything(): void
    {
        $this->actingAs($this->admin);

        foreach (User::query()->whereKeyNot($this->admin->id)->get() as $i => $sales) {
            Attendance::query()->create([
                'legacy_id' => "P-{$i}", 'tanggal' => '2026-12-01', 'username' => $sales->username, 'nama_sales' => $sales->name, 'jam_in' => '08:00:00',
            ]);
        }

        $first = $this->get('/attendance?date=2026-12-01')->assertOk()->assertSee('1 sampai 40 dari 45');
        $this->assertCount(Pagination::PER_PAGE, $first->viewData('rows'));
        $this->assertSame(45, $first->viewData('stats')['hadir']);
        $this->assertCount(5, $this->get('/attendance?date=2026-12-01&page=2')->viewData('rows'));
        // Halaman di luar jangkauan jatuh ke halaman terakhir.
        $this->assertCount(5, $this->get('/attendance?date=2026-12-01&page=99')->viewData('rows'));
    }

    public function test_every_list_page_renders_its_second_page(): void
    {
        $this->actingAs($this->admin);

        $this->assertCount(5, $this->get('/attendance/belum?date=2026-12-01&page=2')->assertOk()->viewData('missing'));
        $this->assertCount(6, $this->get('/users?page=2')->assertOk()->viewData('users'));
        $this->assertCount(5, $this->get('/rekap?page=2')->assertOk()->viewData('rows'));
        $this->assertCount(5, $this->get('/gaji?page=2')->assertOk()->viewData('results'));

        foreach (['/attendance/semua', '/attendance/manual', '/izin/kelola', '/stations', '/statistik-pic', '/import'] as $url) {
            $path = $url === '/statistik-pic' ? route('pic-stats.index') : $url;
            $this->get($path)->assertOk();
        }
    }
}
