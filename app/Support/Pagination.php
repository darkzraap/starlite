<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Jumlah baris per halaman untuk semua tabel data. */
class Pagination
{
    public const PER_PAGE = 40;

    /**
     * Halaman untuk data yang sudah dihitung di PHP. Nomor halaman di luar jangkauan
     * jatuh ke halaman terakhir, supaya tabel tidak tampil kosong setelah datanya berkurang.
     */
    public static function of(Collection $items): LengthAwarePaginator
    {
        $last = max(1, (int) ceil($items->count() / self::PER_PAGE));
        $page = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $last);

        return new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values(),
            $items->count(),
            self::PER_PAGE,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()],
        );
    }
}
