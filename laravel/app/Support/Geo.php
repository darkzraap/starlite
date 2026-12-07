<?php

namespace App\Support;

/** Hitung jarak rute GPS, sama dengan calculateTotalDistanceKm_ di Code.gs. */
final class Geo
{
    /** Lompatan lebih dari ini dianggap anomali GPS (teleport) dan tidak dihitung. */
    public const MAX_JUMP_KM = 50;

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * @param  list<array{lat?: mixed, lng?: mixed}>  $points
     */
    public static function routeKm(array $points): float
    {
        $total = 0.0;
        $last = null;
        foreach ($points as $p) {
            $lat = (float) ($p['lat'] ?? 0);
            $lng = (float) ($p['lng'] ?? 0);
            if ($lat == 0.0 && $lng == 0.0) {
                continue; // titik putus tanpa posisi terakhir
            }
            if ($last !== null) {
                $d = self::distanceKm($last[0], $last[1], $lat, $lng);
                if ($d < self::MAX_JUMP_KM) {
                    $total += $d;
                }
            }
            $last = [$lat, $lng];
        }

        return round($total, 2);
    }

    /** Baca "lat, lng" dari kolom koordinat absensi. Teks lain (mis. penanda MANUAL) menghasilkan null. */
    public static function parse(?string $coordinates): ?array
    {
        if (! $coordinates || ! preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $coordinates, $m)) {
            return null;
        }

        return ['lat' => (float) $m[1], 'lng' => (float) $m[2]];
    }
}
