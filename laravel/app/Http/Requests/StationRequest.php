<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'kota' => ['required', 'string', 'max:100'],
            'nama' => ['required', 'string', 'max:255', Rule::unique('stations', 'nama')->ignore($this->route('station')?->id)],
        ];
    }

    public function attributes(): array
    {
        return ['nama' => 'nama stasiun'];
    }
}
