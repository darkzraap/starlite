<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_login_is_case_insensitive_on_username(): void
    {
        User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'password' => 'rahasia123']);

        $this->post('/login', ['username' => 'BUDI', 'password' => 'rahasia123'])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['username' => 'budi', 'password' => 'rahasia123']);

        $this->post('/login', ['username' => 'budi', 'password' => 'salah'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/import')->assertRedirect('/login');
    }

    public function test_only_admin_can_open_management_pages(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        foreach (['/users', '/users/create', '/stations', '/stations/create', '/settings', '/import'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        foreach ([Roles::SALES, Roles::PIC, Roles::SITE_MANAGER] as $role) {
            $user = User::factory()->role($role)->create();
            $home = $this->actingAs($user)->get('/');
            $role === Roles::SALES ? $home->assertRedirect('/absen') : $home->assertRedirect('/attendance');
            foreach (['/users', '/stations', '/settings', '/import'] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
    }

    public function test_admin_can_create_update_and_delete_users(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->post('/users', [
            'username' => 'sari', 'password' => 'rahasia123', 'role' => Roles::SALES,
            'name' => 'Sari', 'status' => 'Inhouse', 'stasiun' => 'Stasiun Gambir',
        ])->assertRedirect('/users');

        $sari = User::query()->where('username', 'sari')->firstOrFail();
        $this->assertTrue($sari->hasRole(Roles::SALES));
        $this->assertStringStartsWith('USR-', $sari->legacy_id);

        $this->actingAs($admin)->put("/users/{$sari->id}", [
            'username' => 'sari', 'password' => '', 'role' => Roles::PIC, 'name' => 'Sari P',
        ])->assertRedirect('/users');
        $this->assertTrue($sari->fresh()->hasRole(Roles::PIC));

        $this->actingAs($admin)->delete("/users/{$sari->id}")->assertRedirect('/users');
        $this->assertModelMissing($sari);
    }

    public function test_admin_cannot_delete_self(): void
    {
        $admin = User::factory()->role(Roles::ADMIN)->create();
        $this->actingAs($admin)->delete("/users/{$admin->id}");
        $this->assertModelExists($admin);
    }
}
