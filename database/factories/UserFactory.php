<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'username' => Str::lower(fake()->unique()->userName()),
            'name' => fake()->name(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => 'Inhouse',
            'provinsi' => 'Jawa Barat',
            'stasiun' => 'Stasiun Bandung',
            'remember_token' => Str::random(10),
        ];
    }

    public function role(string $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role));
    }
}
