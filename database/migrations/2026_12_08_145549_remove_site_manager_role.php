<?php

use App\Support\Roles;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Role Site Manager dihapus; akun yang masih memakainya dipindah ke PIC. */
    public function up(): void
    {
        $manager = Role::query()->where('name', 'Site Manager')->where('guard_name', 'web')->first();
        if (! $manager) {
            return;
        }

        $pic = Role::findOrCreate(Roles::PIC, 'web');
        foreach ($manager->users()->get() as $user) {
            $user->syncRoles([$pic]);
        }
        $manager->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Role dibuat ulang dengan hak lamanya. Akun yang sudah dipindah ke PIC tidak dikembalikan. */
    public function down(): void
    {
        Role::findOrCreate('Site Manager', 'web')->syncPermissions(['dashboard.view', 'izin.view-all']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
