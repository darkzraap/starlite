<?php

use App\Support\Roles;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Role ODPView: akun yang hanya bisa membuka ODP Maps. Tidak punya permission apa pun. */
    public function up(): void
    {
        Role::findOrCreate(Roles::ODP_VIEW, 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()->where('name', Roles::ODP_VIEW)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
