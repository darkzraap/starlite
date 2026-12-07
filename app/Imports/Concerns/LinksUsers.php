<?php

namespace App\Imports\Concerns;

use App\Models\User;

/** Menautkan baris (absensi, izin) ke akun lewat Username, seperti sheet lama. */
trait LinksUsers
{
    /** @var array<string, int> username huruf kecil => id */
    private array $userIds = [];

    protected function loadUserIds(): void
    {
        $this->userIds = User::query()->pluck('id', 'username')
            ->mapWithKeys(fn ($id, $username) => [strtolower($username) => $id])
            ->all();
    }

    protected function userIdFor(?string $username): ?int
    {
        return $username === null ? null : ($this->userIds[strtolower($username)] ?? null);
    }
}
