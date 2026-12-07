<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Membuat akun Admin pertama sebelum data USERS diimpor. */
#[Signature('starlite:admin {username?} {--name=Administrator}')]
#[Description('Buat atau reset akun Admin STARLITE')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $this->callSilently('db:seed', ['--class' => RolesSeeder::class, '--force' => true]);

        $username = $this->argument('username') ?: text('Username admin', required: true);
        $plain = password('Password (minimal 8 karakter)', required: true, validate: fn ($v) => strlen($v) < 8 ? 'Minimal 8 karakter.' : null);

        $user = User::query()->firstOrNew(['username' => $username]);
        $user->fill(['name' => $user->name ?: $this->option('name'), 'password' => $plain])->save();
        $user->syncRoles([Roles::ADMIN]);

        $this->components->info("Akun Admin \"{$username}\" siap dipakai.");

        return self::SUCCESS;
    }
}
