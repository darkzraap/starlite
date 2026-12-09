<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Clock-out susulan: foto, lokasi, dan alasan tidak clock-out. Alasan tanpa kunjungan ODP dicek di service. */
class LateClockOutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'alasan_susulan' => ['required', 'string', 'min:10', 'max:500'],
            'alasan_odp' => ['nullable', 'string', 'min:10', 'max:500'],
            ...LocationRules::rules(),
        ];
    }

    public function attributes(): array
    {
        return [
            'alasan_susulan' => 'alasan tidak clock-out',
            'alasan_odp' => 'alasan tidak ada kunjungan ODP',
            ...LocationRules::attributes(),
        ];
    }

    public function messages(): array
    {
        return LocationRules::messages();
    }
}
