<?php

namespace Database\Seeders;

use App\Support\Roles;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Membuat role dan permission STARLITE. Aman dijalankan berulang. */
class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Roles::PERMISSIONS as $roleName => $permissions) {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
            Role::findOrCreate($roleName, 'web')->syncPermissions($permissions);
        }

        foreach (Roles::EXTRA as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // Super Admin tidak perlu permission eksplisit: Gate::before meloloskan semuanya.
        Role::findOrCreate(Roles::SUPER_ADMIN, 'web');
    }
}
