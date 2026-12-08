<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var User|null $user */
        $user = $this->route('user');

        return [
            'username' => [
                'required', 'string', 'max:60', 'regex:/^\S+$/',
                Rule::unique('users', 'username')->ignore($user?->id),
            ],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6', 'max:100'],
            'role' => ['required', Rule::in(Roles::ALL)],
            'name' => ['required', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(User::STATUSES)],
            'provinsi' => ['nullable', 'string', 'max:100'],
            'stasiun' => ['nullable', 'string', 'max:255'],
            // Selain akun PIC, kolom PIC dipilih dari akun ber-role PIC. Nilai lama yang belum diubah tetap diterima.
            'pic' => [
                'nullable', 'string', 'max:255',
                Rule::when($this->input('role') !== Roles::PIC, [Rule::in(array_filter([...User::picNames(), $user?->pic]))]),
            ],
            'tanggal_masuk' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'pic' => 'PIC',
            'tanggal_masuk' => 'tanggal masuk',
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username tidak boleh mengandung spasi.',
            'pic.in' => 'Pilih PIC dari daftar akun ber-role PIC.',
        ];
    }
}
