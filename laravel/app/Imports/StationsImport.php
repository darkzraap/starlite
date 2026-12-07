<?php

namespace App\Imports;

use App\Models\Station;
use Illuminate\Database\Eloquent\Model;

class StationsImport extends ImportTarget
{
    public function key(): string
    {
        return 'stations';
    }

    public function label(): string
    {
        return 'Stasiun';
    }

    public function sheetName(): string
    {
        return 'STASIUN';
    }

    public function description(): string
    {
        return 'Daftar stasiun per kota yang dipakai di form akun dan clock-in.';
    }

    public function columns(): array
    {
        return [
            new Column('ID_Stasiun', note: 'Kunci pencocokan. Kalau kosong, dicocokkan lewat Nama_Stasiun.'),
            new Column('Kota', required: true),
            new Column('Nama_Stasiun', required: true, aliases: ['Stasiun', 'Nama']),
            new Column('Updated_At', note: 'Diabaikan, waktu impor yang dicatat.'),
        ];
    }

    public function previewColumns(): array
    {
        return ['ID_Stasiun', 'Kota', 'Nama_Stasiun'];
    }

    public function parse(RowContext $row): ?array
    {
        $attributes = [
            'legacy_id' => $row->text('ID_Stasiun', max: 40),
            'kota' => $row->text('Kota', required: true, max: 100),
            'nama' => $row->text('Nama_Stasiun', required: true),
        ];

        return $row->failed() ? null : $attributes;
    }

    public function rowKey(array $attributes): string
    {
        return mb_strtolower($attributes['nama']);
    }

    public function findExisting(array $attributes): ?Model
    {
        if ($attributes['legacy_id']) {
            $station = Station::query()->where('legacy_id', $attributes['legacy_id'])->first();
            if ($station) {
                return $station;
            }
        }

        return Station::query()->whereRaw('LOWER(nama) = ?', [mb_strtolower($attributes['nama'])])->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        if ($existing && $attributes['legacy_id'] === null) {
            unset($attributes['legacy_id']);
        }
        ($existing ?? new Station)->fill($attributes)->save();
    }
}
