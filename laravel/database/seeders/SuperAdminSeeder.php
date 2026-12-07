<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Membuat (atau memperbarui) akun Super Admin dari SUPER_ADMIN_* di .env.
 * Super Admin lolos semua pengecekan permission lewat Gate::before di AppServiceProvider.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('starlite.super_admin');
        if (blank($config['email']) || blank($config['password'])) {
            throw new RuntimeException('Isi SUPER_ADMIN_EMAIL dan SUPER_ADMIN_PASSWORD di .env sebelum menjalankan SuperAdminSeeder.');
        }

        $user = User::query()->firstOrNew(['email' => strtolower($config['email'])]);
        $user->fill([
            'username' => $user->username ?: $config['username'],
            'name' => $user->name ?: $config['name'],
            'password' => $config['password'],
        ])->save();

        $user->syncRoles([Roles::SUPER_ADMIN]);
    }
}
