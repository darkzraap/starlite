<?php

namespace App\Imports;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Model;

class UsersImport extends ImportTarget
{
    public function key(): string
    {
        return 'users';
    }

    public function label(): string
    {
        return 'Akun';
    }

    public function sheetName(): string
    {
        return 'USERS';
    }

    public function description(): string
    {
        return 'Akun Admin, PIC, dan Sales (role Site Manager di sheet dibaca sebagai PIC). Password dari sheet disimpan ter-hash. Kalau kolom Password kosong, password akun yang sudah ada tidak diubah.';
    }

    public function columns(): array
    {
        return [
            new Column('ID_User', note: 'Kunci pencocokan. Kalau kosong, dicocokkan lewat Username.'),
            new Column('Username', required: true),
            new Column('Password', note: 'Wajib untuk akun baru.'),
            new Column('Role', required: true, note: implode(', ', Roles::ALL)),
            new Column('Nama_Sales', required: true, aliases: ['Nama']),
            new Column('Status', note: implode(' atau ', User::STATUSES)),
            new Column('Provinsi'),
            new Column('Stasiun'),
            new Column('PIC'),
            new Column('Tanggal_Masuk'),
        ];
    }

    public function previewColumns(): array
    {
        return ['ID_User', 'Username', 'Role', 'Nama_Sales', 'Stasiun', 'PIC'];
    }

    public function parse(RowContext $row): ?array
    {
        $attributes = [
            'legacy_id' => $row->text('ID_User', max: 40),
            'username' => $row->text('Username', required: true, max: 60),
            'password' => $row->text('Password'),
            'role' => null,
            'name' => $row->text('Nama_Sales', required: true),
            'status' => $row->text('Status', max: 40),
            'provinsi' => $row->text('Provinsi', max: 100),
            'stasiun' => $row->text('Stasiun'),
            'pic' => $row->text('PIC'),
            'tanggal_masuk' => $row->date('Tanggal_Masuk'),
        ];

        $rawRole = $row->text('Role', required: true);
        if ($rawRole !== null) {
            $attributes['role'] = Roles::normalize($rawRole);
            if ($attributes['role'] === null) {
                $row->errors[] = "Role \"{$rawRole}\" tidak dikenal (pilihan: ".implode(', ', Roles::ALL).')';
            }
        }

        if ($attributes['username'] !== null && preg_match('/\s/', $attributes['username'])) {
            $row->errors[] = 'Username tidak boleh mengandung spasi';
        }

        if ($attributes['status'] !== null && ! in_array($attributes['status'], User::STATUSES, true)) {
            $row->warnings[] = "Status \"{$attributes['status']}\" bukan Inhouse/Freelance";
        }

        if ($row->failed()) {
            return null;
        }

        $existing = $this->findExisting($attributes);
        if ($attributes['password'] === null && $existing === null) {
            $row->errors[] = 'Password wajib diisi untuk akun baru';

            return null;
        }

        $owner = User::query()->whereRaw('LOWER(username) = ?', [strtolower($attributes['username'])])->first();
        if ($existing && $owner && ! $owner->is($existing)) {
            $row->errors[] = "Username \"{$attributes['username']}\" sudah dipakai akun lain ({$owner->legacy_id})";

            return null;
        }

        return $attributes;
    }

    public function rowKey(array $attributes): string
    {
        return strtolower($attributes['username']);
    }

    public function findExisting(array $attributes): ?Model
    {
        if ($attributes['legacy_id']) {
            $user = User::query()->where('legacy_id', $attributes['legacy_id'])->first();
            if ($user) {
                return $user;
            }
        }

        return User::query()->whereRaw('LOWER(username) = ?', [strtolower($attributes['username'])])->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        $role = $attributes['role'];
        unset($attributes['role']);
        if ($attributes['password'] === null) {
            unset($attributes['password']);
        }
        if ($existing && $attributes['legacy_id'] === null) {
            unset($attributes['legacy_id']);
        }

        /** @var User $user */
        $user = $existing ?? new User;
        $user->fill($attributes)->save();
        $user->syncRoles([$role]);
    }
}
