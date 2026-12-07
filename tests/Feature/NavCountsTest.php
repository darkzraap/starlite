<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\NavCounts;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavCountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);

        foreach (['budi' => 'Arya', 'rina' => 'Arya', 'tono' => 'Sinta'] as $username => $pic) {
            User::factory()->role(Roles::SALES)->create(['username' => $username, 'pic' => $pic]);
        }

        $today = now('Asia/Jakarta')->toDateString();
        Attendance::query()->create(['legacy_id' => 'ABS-1', 'tanggal' => $today, 'username' => 'BUDI', 'jam_in' => '08:00:00']);
        Attendance::query()->create(['legacy_id' => 'ABS-2', 'tanggal' => $today, 'username' => 'tono', 'jam_in' => '08:00:00']);
        Attendance::query()->create(['legacy_id' => 'ABS-3', 'tanggal' => now('Asia/Jakarta')->subDay()->toDateString(), 'username' => 'rina', 'jam_in' => '08:00:00']);

        LeaveRequest::query()->create(['legacy_id' => 'IZN-1', 'username' => 'rina', 'pic' => 'Arya', 'tanggal_izin' => [$today], 'jumlah_hari' => 1, 'status' => 'Pending']);
        LeaveRequest::query()->create(['legacy_id' => 'IZN-2', 'username' => 'tono', 'pic' => 'Sinta', 'tanggal_izin' => [$today], 'jumlah_hari' => 1, 'status' => 'Pending']);
        LeaveRequest::query()->create(['legacy_id' => 'IZN-3', 'username' => 'budi', 'pic' => 'Arya', 'tanggal_izin' => [$today], 'jumlah_hari' => 1, 'status' => 'Approved']);
    }

    public function test_counts_follow_the_viewer_scope_and_only_pending_leaves(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->assertSame(['attendance.index' => 2, 'attendance.missing' => 1, 'izin.index' => 2], app(NavCounts::class)->for($admin));

        // PIC Arya hanya menghitung budi dan rina.
        $pic = User::factory()->role(Roles::PIC)->create(['name' => 'Arya', 'pic' => 'Arya']);
        $this->assertSame(['attendance.index' => 1, 'attendance.missing' => 1, 'izin.index' => 1], app(NavCounts::class)->for($pic));

        $this->actingAs($pic)->get('/attendance')->assertOk()->assertSee('<sup class="ui-nav-count"', false)->assertSee('class="bn-count"', false);
    }
}
