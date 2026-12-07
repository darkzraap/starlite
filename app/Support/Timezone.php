<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Zona waktu kerja sales berdasarkan provinsi, sama dengan getTimezoneByProvinsi_ di Code.gs:
 * Maluku/Papua = WIT, Bali/Nusa Tenggara/Kalimantan Selatan-Timur-Utara/Sulawesi = WITA, lainnya WIB.
 */
final class Timezone
{
    private const WIT = ['maluku', 'papua', 'ambon', 'jayapura', 'sorong', 'merauke', 'timika', 'ternate'];

    private const WITA = [
        'bali', 'nusa tenggara', 'ntb', 'ntt', 'kalimantan selatan', 'kalsel',
        'kalimantan timur', 'kaltim', 'kalimantan utara', 'kaltara', 'sulawesi',
        'sulsel', 'sulut', 'sulteng', 'sultra', 'sulbar', 'gorontalo', 'makassar',
        'manado', 'denpasar', 'balikpapan', 'samarinda', 'banjarmasin', 'lombok', 'kupang',
    ];

    /** @return array{tz: string, label: string} */
    public static function forProvinsi(?string $provinsi): array
    {
        $p = strtolower((string) $provinsi);
        foreach (self::WIT as $needle) {
            if (str_contains($p, $needle)) {
                return ['tz' => 'Asia/Jayapura', 'label' => 'WIT'];
            }
        }
        foreach (self::WITA as $needle) {
            if (str_contains($p, $needle)) {
                return ['tz' => 'Asia/Makassar', 'label' => 'WITA'];
            }
        }

        return ['tz' => 'Asia/Jakarta', 'label' => 'WIB'];
    }

    public static function nowFor(?string $provinsi): CarbonImmutable
    {
        return CarbonImmutable::now(self::forProvinsi($provinsi)['tz']);
    }
}
