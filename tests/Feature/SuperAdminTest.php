<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('starlite.super_admin', [
            'email' => 'Owner@Example.test', 'username' => 'owner', 'name' => 'Owner', 'password' => 'rahasia-panjang-1',
        ]);
        $this->seed(RolesSeeder::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_seeder_creates_super_admin_and_is_idempotent(): void
    {
        $this->seed(SuperAdminSeeder::class);

        $user = User::query()->where('email', 'owner@example.test')->sole();
        $this->assertTrue($user->hasRole(Roles::SUPER_ADMIN));
        $this->assertTrue(Hash::check('rahasia-panjang-1', $user->password));
    }

    public function test_super_admin_logs_in_with_email_and_passes_every_permission(): void
    {
        $this->post('/login', ['username' => 'OWNER@example.test', 'password' => 'rahasia-panjang-1'])->assertRedirect('/');

        foreach (['/users', '/hak-akses', '/stations', '/settings', '/import', '/attendance', '/attendance/belum'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_super_admin_account_cannot_be_changed_from_user_form(): void
    {
        $owner = User::query()->where('username', 'owner')->sole();
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->get("/users/{$owner->id}/edit")->assertForbidden();
        $this->actingAs($admin)->delete("/users/{$owner->id}")->assertForbidden();
        $this->assertModelExists($owner);
    }

    public function test_seeder_refuses_without_credentials(): void
    {
        config()->set('starlite.super_admin.password', null);
        $this->expectExceptionMessage('SUPER_ADMIN_PASSWORD');
        $this->seed(SuperAdminSeeder::class);
    }
}
