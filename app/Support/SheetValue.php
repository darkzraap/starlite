<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Membaca nilai sel hasil ekspor CSV Google Sheets.
 *
 * Aturannya mengikuti helper di Code.gs (formatRowDate_, formatHHMM_, cleanNumber_):
 * apostrof di depan dibuang, tanggal boleh Y-m-d / d/m/Y / m/d/Y, angka boleh memakai koma desimal.
 * Setiap parser mengembalikan null untuk sel kosong dan melempar InvalidValue untuk isi yang tidak terbaca.
 */
final class SheetValue
{
    public static function text(mixed $value): ?string
    {
        $s = trim(ltrim(trim((string) $value), "'"));

        return $s === '' ? null : $s;
    }

    /** Tanggal ke Y-m-d. */
    public static function date(mixed $value): ?string
    {
        $s = self::text($value);
        if ($s === null) {
            return null;
        }

        // 2026-11-03T00:00:00.000Z atau "2026-11-03 08:00:00"
        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})(?:[T ].*)?$/', $s, $m)) {
            return self::ymd((int) $m[1], (int) $m[2], (int) $m[3], $s);
        }

        // d/m/Y, tetapi jika angka kedua > 12 berarti m/d/Y (aturan formatRowDate_).
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})(?:\s.*)?$/', $s, $m)) {
            [$day, $month] = [(int) $m[1], (int) $m[2]];
            if ($month > 12) {
                [$day, $month] = [$month, $day];
            }

            return self::ymd((int) $m[3], $month, $day, $s);
        }

        // Tanggal bertuliskan nama bulan, mis. "3 Nov 2026".
        try {
            return CarbonImmutable::parse($s)->format('Y-m-d');
        } catch (\Throwable) {
            throw new InvalidValue("tanggal \"{$s}\" tidak dikenali");
        }
    }

    /** Jam ke H:i:s. Menerima 8:05, 08:05:12, 8.05, dan "08:05:12 WIB". */
    public static function time(mixed $value): ?string
    {
        $s = self::text($value);
        if ($s === null) {
            return null;
        }

        // Google Sheets kadang mengekspor jam sebagai "1899-12-30 08:05:00".
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ](.+)$/', $s, $m)) {
            $s = $m[1];
        }

        if (! preg_match('/^(\d{1,2})[:.](\d{2})(?:[:.](\d{2}))?/', $s, $m)) {
            throw new InvalidValue("jam \"{$s}\" tidak dikenali");
        }
        [$h, $i, $sec] = [(int) $m[1], (int) $m[2], (int) ($m[3] ?? 0)];
        if ($h > 23 || $i > 59 || $sec > 59) {
            throw new InvalidValue("jam \"{$s}\" di luar rentang");
        }

        return sprintf('%02d:%02d:%02d', $h, $i, $sec);
    }

    /** Jam ke H:i, untuk setting MAX_CLOCK_IN / MIN_CLOCK_OUT. */
    public static function hourMinute(mixed $value): ?string
    {
        $t = self::time($value);

        return $t === null ? null : substr($t, 0, 5);
    }

    /** Tanggal + jam ke Y-m-d H:i:s. Jika jam tidak ada, dipakai 00:00:00. */
    public static function dateTime(mixed $value): ?string
    {
        $s = self::text($value);
        if ($s === null) {
            return null;
        }

        if (preg_match('/^(\S+)[T ](\d{1,2}[:.]\d{2}(?:[:.]\d{2})?)/', $s, $m)) {
            return self::date($m[1]).' '.self::time($m[2]);
        }

        return self::date($s).' 00:00:00';
    }

    /** Angka desimal. "1,25" dan "1.234,5" dibaca sebagai format Indonesia. */
    public static function number(mixed $value): ?float
    {
        $s = self::text($value);
        if ($s === null) {
            return null;
        }
        $s = str_replace(' ', '', $s);

        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            // Koma adalah pemisah desimal; titik pemisah ribuan.
            $s = str_replace(['.', ','], ['', '.'], $s);
        } else {
            $s = str_replace(',', '', $s);
        }

        if (! is_numeric($s)) {
            throw new InvalidValue("angka \"{$value}\" tidak terbaca");
        }

        return (float) $s;
    }

    /** Bilangan bulat tidak negatif (jumlah visit, WO, HC). */
    public static function count(mixed $value): ?int
    {
        $n = self::number($value);
        if ($n === null) {
            return null;
        }
        if ($n < 0 || floor($n) !== $n) {
            throw new InvalidValue("\"{$value}\" harus bilangan bulat 0 atau lebih");
        }

        return (int) $n;
    }

    /** Daftar tanggal dipisah koma, mis. kolom Tanggal_Izin: "2026-11-03, 2026-11-04". */
    public static function dateList(mixed $value): array
    {
        $s = self::text($value);
        if ($s === null) {
            return [];
        }

        $dates = [];
        foreach (preg_split('/\s*[,;]\s*/', $s) as $part) {
            if ($part !== '') {
                $dates[] = self::date($part);
            }
        }
        $dates = array_values(array_unique($dates));
        sort($dates);

        return $dates;
    }

    private static function ymd(int $y, int $m, int $d, string $original): string
    {
        if (! checkdate($m, $d, $y)) {
            throw new InvalidValue("tanggal \"{$original}\" tidak valid");
        }

        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }
}
