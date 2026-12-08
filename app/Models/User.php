<?php

namespace App\Models;

use App\Support\Roles;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['legacy_id', 'username', 'email', 'name', 'password', 'status', 'provinsi', 'stasiun', 'pic', 'tanggal_masuk'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const STATUSES = ['Inhouse', 'Freelance'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'tanggal_masuk' => 'date',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Roles::SUPER_ADMIN);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** Nama role utama (akun lama selalu punya satu role). */
    public function roleName(): ?string
    {
        return $this->getRoleNames()->first();
    }

    /**
     * Nama PIC yang diwakili akun ber-role PIC: kolom PIC, kalau kosong pakai nama akun.
     * Sama dengan picName di Code.gs.
     */
    public function picName(): string
    {
        $pic = trim((string) $this->pic);

        return ($pic !== '' && $pic !== '-') ? $pic : $this->name;
    }

    /**
     * Nama PIC dari semua akun ber-role PIC, untuk pilihan PIC atasan di form akun.
     *
     * @return list<string>
     */
    public static function picNames(): array
    {
        return static::role(Roles::PIC)->orderBy('name')->get()
            ->map(fn (User $pic) => $pic->picName())->unique()->values()->all();
    }
}
