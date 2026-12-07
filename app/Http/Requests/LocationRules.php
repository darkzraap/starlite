<?php

namespace App\Http\Requests;

/** Aturan foto selfie dan lokasi GPS yang sama untuk clock-in dan clock-out. */
final class LocationRules
{
    public static function rules(): array
    {
        return [
            'foto' => ['required', 'image', 'max:12288'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public static function attributes(): array
    {
        return ['foto' => 'foto selfie', 'lat' => 'lokasi', 'lng' => 'lokasi'];
    }

    public static function messages(): array
    {
        return [
            'lat.required' => 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi, lalu coba lagi.',
            'lng.required' => 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi, lalu coba lagi.',
        ];
    }
}
