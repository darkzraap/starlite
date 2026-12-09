<?php

namespace Tests\Feature;

use App\Models\Odp;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PermissionAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function superAdmin(): User
    {
        return User::factory()->role(Roles::SUPER_ADMIN)->create();
    }

    public function test_only_super_admin_opens_access_menu(): void
    {
        $this->actingAs($this->superAdmin())->get('/hak-akses')->assertOk();
        foreach ([Roles::ADMIN, Roles::PIC, Roles::SALES] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->get('/hak-akses')->assertForbidden();
        }
    }

    public function test_odp_view_account_only_opens_odp_maps(): void
    {
        $bandung = Station::query()->create(['nama' => 'Stasiun Bandung', 'kota' => 'Bandung']);
        $gambir = Station::query()->create(['nama' => 'Stasiun Gambir', 'kota' => 'Jakarta']);
        Odp::query()->create(['station_id' => $bandung->id, 'kode' => 'ODP-BDG', 'odc' => 'ODC-1', 'latitude' => -6.9, 'longitude' => 107.6]);
        Odp::query()->create(['station_id' => $gambir->id, 'kode' => 'ODP-GBR', 'odc' => 'ODC-2', 'latitude' => -6.17, 'longitude' => 106.83]);
        $viewer = User::factory()->role(Roles::ODP_VIEW)->create();

        $this->actingAs($viewer)->get('/')->assertRedirect(route('odp-maps.index'));
        // Tidak dibatasi stasiun bertugas seperti Sales: semua ODP berkoordinat tampil.
        $map = $this->actingAs($viewer)->get('/odp-maps')->assertOk()->assertDontSee('Attendance Harian');
        $this->assertSame(['ODP-BDG', 'ODP-GBR'], $map->viewData('points')->pluck('kode')->all());

        foreach (['/attendance', '/attendance/kunjungan-odp', '/izin/kelola', '/users', '/odp', '/gaji', '/absen'] as $url) {
            $this->actingAs($viewer)->get($url)->assertForbidden();
        }
    }

    public function test_site_manager_accounts_become_pic_when_the_role_is_removed(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(Role::findOrCreate('Site Manager', 'web'));

        (require database_path('migrations/2026_12_08_145549_remove_site_manager_role.php'))->up();

        $this->assertSame(['PIC'], $manager->fresh()->getRoleNames()->all());
        $this->assertFalse(Role::query()->where('name', 'Site Manager')->exists());
        $this->assertNotContains('Site Manager', Roles::ALL);
        // Sheet USERS lama yang masih menulis Site Manager tetap bisa diimpor sebagai PIC.
        $this->assertSame(Roles::PIC, Roles::normalize(' Site Manager '));
    }

    public function test_extra_permission_is_granted_per_account_and_role_ones_stay(): void
    {
        $pic = User::factory()->role(Roles::PIC)->create(['name' => 'Arya', 'pic' => 'Arya']);
        $this->actingAs($pic)->get('/gaji')->assertForbidden();

        $this->actingAs($this->superAdmin())
            ->put("/hak-akses/{$pic->id}", ['permissions' => ['gaji.view', 'dashboard.view']])
            ->assertRedirect('/hak-akses');

        $pic = $pic->fresh();
        $this->assertSame(['gaji.view'], $pic->getDirectPermissions()->pluck('name')->all());
        $this->assertTrue($pic->can('dashboard.view'));
        $this->actingAs($pic)->get('/gaji')->assertOk();

        $this->actingAs($this->superAdmin())->put("/hak-akses/{$pic->id}", ['permissions' => []]);
        $this->assertCount(0, $pic->fresh()->getDirectPermissions());
        $this->actingAs($pic->fresh())->get('/gaji')->assertForbidden();
    }

    public function test_sales_and_super_admin_accounts_cannot_be_edited(): void
    {
        $super = $this->superAdmin();
        $sales = User::factory()->role(Roles::SALES)->create();

        $this->actingAs($super)->get("/hak-akses/{$sales->id}")->assertNotFound();
        $this->actingAs($super)->put("/hak-akses/{$super->id}", ['permissions' => ['gaji.view']])->assertNotFound();
        $this->actingAs($super)->put('/hak-akses/'.User::factory()->role(Roles::PIC)->create()->id, ['permissions' => ['attendance.submit']])->assertSessionHasErrors('permissions.0');
    }

    public function test_home_redirects_to_first_allowed_page_and_overview_is_gone(): void
    {
        $this->actingAs(User::factory()->role(Roles::PIC)->create())->get('/')->assertRedirect('/attendance');
        $this->actingAs(User::factory()->create())->get('/')->assertForbidden();
    }

    public function test_sidebar_groups_follow_the_new_structure(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/attendance')->assertOk()->getContent();

        // Ringkasan semua sales (rentang tanggal) ada di atas Attendance Harian.
        $this->assertLessThan(strpos($html, '>Attendance Harian<'), strpos($html, 'href="'.route('attendance.overview').'"'));
        foreach (['Data Harian', 'Data Pengajuan Izin &amp; Absensi Manual', 'Data Keseluruhan &amp; Gaji Sales', 'Hak Akses'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_admin_can_reset_password_and_sees_it_once(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $sales = User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'password' => 'lama12345']);

        $res = $this->actingAs($admin)->post("/users/{$sales->id}/reset-password")->assertRedirect();
        $new = session('pic_created')[0]['password'];

        $this->assertSame(10, strlen($new));
        $this->assertTrue(\Hash::check($new, $sales->fresh()->password));
        $this->actingAs($admin)->get('/users')->assertOk()->assertSee('Catat sekarang');
        $this->actingAs($admin)->get('/users')->assertDontSee('Catat sekarang');
    }
}
