<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        foreach ([Roles::ADMIN, Roles::PIC, Roles::SITE_MANAGER, Roles::SALES] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->get('/hak-akses')->assertForbidden();
        }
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

        $this->assertStringNotContainsString('Ringkasan', $html);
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
