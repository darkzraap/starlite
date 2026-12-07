<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClockInRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'stasiun_in' => ['required', 'array', 'min:1'],
            'stasiun_in.*' => ['string', 'max:255'],
            'target_visit' => ['required', 'integer', 'min:0', 'max:999'],
            'target_closing_hc' => ['nullable', 'integer', 'min:0', 'max:999'],
            'visit_kemana_in' => ['required', 'string', 'max:500'],
            'odp_ids' => ['nullable', 'array', 'max:100'],
            'odp_ids.*' => ['integer', 'distinct'],
            ...LocationRules::rules(),
        ];
    }

    public function attributes(): array
    {
        return [
            'stasiun_in' => 'stasiun bertugas',
            'target_visit' => 'target kunjungan',
            'target_closing_hc' => 'target closing HC',
            'visit_kemana_in' => 'rencana wilayah kunjungan',
            'odp_ids' => 'rencana kunjungan ODP',
            ...LocationRules::attributes(),
        ];
    }

    public function messages(): array
    {
        return LocationRules::messages();
    }
}
