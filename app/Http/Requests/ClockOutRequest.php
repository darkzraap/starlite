<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClockOutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Kolom CID kosong di akhir daftar tidak dihitung.
        $this->merge([
            'cid' => array_values(array_filter(array_map('trim', (array) $this->input('cid', [])), fn ($v) => $v !== '')),
        ]);
    }

    public function rules(): array
    {
        return [
            'stasiun_out' => ['required', 'array', 'min:1'],
            'stasiun_out.*' => ['string', 'max:255'],
            'visit_kemana_out' => ['required', 'string', 'max:500'],
            'aktual_wo' => ['required', 'integer', 'min:0', 'max:200'],
            'aktual_hc' => ['required', 'integer', 'min:0', 'max:200'],
            'pending_wo' => ['required', 'integer', 'min:0', 'max:200'],
            // Aturan lama: jumlah Customer ID harus sama dengan Realisasi WO.
            'cid' => ['array', 'size:'.(int) $this->input('aktual_wo', 0)],
            'cid.*' => ['string', 'max:40'],
            ...LocationRules::rules(),
        ];
    }

    public function attributes(): array
    {
        return [
            'stasiun_out' => 'stasiun yang dikunjungi',
            'visit_kemana_out' => 'realisasi wilayah kunjungan',
            'aktual_wo' => 'realisasi WO',
            'aktual_hc' => 'realisasi HC',
            'pending_wo' => 'pending WO',
            'cid' => 'Customer ID',
            ...LocationRules::attributes(),
        ];
    }

    public function messages(): array
    {
        return [
            'cid.size' => 'Isi :size nomor Customer ID, sama dengan Realisasi WO.',
            ...LocationRules::messages(),
        ];
    }
}
