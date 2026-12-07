<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesSeeder::class);

        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        if (filled(config('starlite.super_admin.email')) && filled(config('starlite.super_admin.password'))) {
            $this->call(SuperAdminSeeder::class);
        } else {
            $this->command?->warn('SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD belum diisi di .env, akun Super Admin dilewati.');
        }
    }
}
