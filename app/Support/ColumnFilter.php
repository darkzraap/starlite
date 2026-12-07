<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Filter per kolom untuk tabel data, dijalankan di server sehingga berlaku untuk seluruh halaman.
 * Isian dikirim sebagai ?f[kunci]=teks; kunci sama dengan atribut data-filter di kepala kolom.
 * Semua filter yang terisi harus cocok (DAN); tiap filter mencari teks yang memuat isian, tanpa beda huruf besar/kecil.
 */
final class ColumnFilter
{
    public const PARAM = 'f';

    private const MAX_LENGTH = 100;

    /**
     * Isian filter yang terisi: kunci => teks.
     *
     * @return array<string, string>
     */
    public static function terms(?Request $request = null): array
    {
        $raw = ($request ?? request())->query(self::PARAM);
        if (! is_array($raw)) {
            return [];
        }

        $terms = [];
        foreach ($raw as $key => $value) {
            if (is_string($key) && is_scalar($value) && ($text = trim((string) $value)) !== '') {
                $terms[$key] = mb_substr($text, 0, self::MAX_LENGTH);
            }
        }

        return $terms;
    }

    public static function active(?Request $request = null): bool
    {
        return self::terms($request) !== [];
    }

    /**
     * Saring query database. Nilai kolom: nama kolom, daftar kolom (cocok salah satu), atau
     * Closure(Builder $query, string $term) untuk kolom yang tampilannya berbeda dari isi database.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @param  array<string, string|list<string>|Closure(Builder, string): mixed>  $columns
     * @return TBuilder
     */
    public static function query(Builder $query, array $columns, ?Request $request = null): Builder
    {
        foreach (array_intersect_key(self::terms($request), $columns) as $key => $term) {
            $column = $columns[$key];
            if ($column instanceof Closure) {
                $query->where(fn (Builder $q) => $column($q, $term));

                continue;
            }

            $like = self::like($term);
            $query->where(function (Builder $q) use ($column, $like) {
                foreach ((array) $column as $name) {
                    $q->orWhere($name, 'like', $like);
                }
            });
        }

        return $query;
    }

    /**
     * Saring data yang sudah ada di PHP. Nilai kolom: Closure yang mengembalikan teks yang tampil di sel.
     *
     * @template TItem
     *
     * @param  Collection<int, TItem>  $items
     * @param  array<string, Closure(TItem): mixed>  $columns
     * @return Collection<int, TItem>
     */
    public static function collection(Collection $items, array $columns, ?Request $request = null): Collection
    {
        $terms = array_intersect_key(self::terms($request), $columns);
        if ($terms === []) {
            return $items;
        }

        return $items->filter(function (mixed $item) use ($terms, $columns): bool {
            foreach ($terms as $key => $term) {
                if (! self::contains(self::text($columns[$key]($item)), $term)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /**
     * Kolom berisi label tetap (mis. status): pilih label yang memuat isian, lalu terapkan syaratnya.
     * Tidak ada label yang cocok berarti tidak ada baris.
     *
     * @param  array<string, Closure(Builder): mixed>  $labels  label tampil => syarat query
     * @return Closure(Builder, string): void
     */
    public static function labels(array $labels): Closure
    {
        return function (Builder $query, string $term) use ($labels): void {
            $matched = array_filter($labels, fn (string $label) => self::contains($label, $term), ARRAY_FILTER_USE_KEY);
            if ($matched === []) {
                $query->whereRaw('1 = 0');

                return;
            }
            foreach ($matched as $condition) {
                $query->orWhere(fn (Builder $q) => $condition($q));
            }
        };
    }

    /**
     * Kolom tanggal: isian 07/12/2026 atau 07-12-2026 mencari tanggal itu; selain itu dicari di format Y-m-d.
     *
     * @return Closure(Builder, string): void
     */
    public static function date(string $column): Closure
    {
        return function (Builder $query, string $term) use ($column): void {
            if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $term, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                $query->whereDate($column, sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]));

                return;
            }
            $query->where($column, 'like', self::like($term));
        };
    }

    public static function like(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }

    private static function contains(string $haystack, string $term): bool
    {
        return str_contains(mb_strtolower($haystack), mb_strtolower($term));
    }

    private static function text(mixed $value): string
    {
        return is_array($value) ? implode(' ', array_map(fn ($v) => (string) $v, $value)) : (string) $value;
    }
}
