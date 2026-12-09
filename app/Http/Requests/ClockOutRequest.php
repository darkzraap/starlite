<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Clock-out cukup foto dan lokasi. Hasil hari itu dihitung dari data rumah di Kunjungan ODP. */
class ClockOutRequest extends FormRequest
{
    public function rules(): array
    {
        return LocationRules::rules();
    }

    public function attributes(): array
    {
        return LocationRules::attributes();
    }

    public function messages(): array
    {
        return LocationRules::messages();
    }
}
