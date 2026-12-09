<?php

namespace App\Imports;

use App\Models\Station;

/**
 * ODP Track semua stasiun dalam satu file: sama dengan impor per stasiun, ditambah kolom Stasiun di tiap baris.
 * Isi file yang terbaru berlaku: port yang sudah ada diperbarui, dan ODP boleh pindah stasiun.
 */
class OdpAllStationsImport extends OdpImport
{
    /** @var array<string, Station> nama stasiun (huruf kecil) => stasiun */
    private array $stationsByName = [];

    public function key(): string
    {
        return 'odp-all';
    }

    public function label(): string
    {
        return 'ODP Track semua stasiun';
    }

    public function description(): string
    {
        return 'Port ODP seluruh stasiun dalam satu file, dengan kolom Stasiun di setiap baris.';
    }

    public function needsStation(): bool
    {
        return false;
    }

    /** Diimpor dari halaman ODP Track, bukan dari Impor Data umum. */
    public function listed(): bool
    {
        return false;
    }

    public function homeUrl(): string
    {
        return route('odp.index');
    }

    /** Template satu stasiun tidak punya kolom Stasiun; tolak dengan arahan yang jelas. */
    public function checkFile(TabularFile $file): ?string
    {
        foreach ($file->preamble() as $line) {
            if (preg_match('/Stasiun ID \d+/', $line)) {
                return 'File ini template satu stasiun. Impor di halaman stasiunnya, atau unduh template semua stasiun.';
            }
        }

        return null;
    }

    public function columns(): array
    {
        $columns = parent::columns();
        array_splice($columns, 1, 0, [new Column('Stasiun', required: true, note: 'Nama stasiun persis seperti di sheet Data Stasiun. Huruf besar kecil tidak berpengaruh.')]);

        return $columns;
    }

    public function previewColumns(): array
    {
        return ['Stasiun', 'Kode ODP', 'ODC', 'Port', 'Status Port', 'ID Pelanggan'];
    }

    public function boot(): void
    {
        parent::boot();
        $this->stationsByName = Station::query()->get()
            ->keyBy(fn (Station $s) => mb_strtolower(trim($s->nama)))
            ->all();
    }

    protected function stationFor(RowContext $row): ?Station
    {
        $name = $row->text('Stasiun', required: true);
        if ($name === null) {
            return null;
        }

        $station = $this->stationsByName[mb_strtolower(trim($name))] ?? null;
        if (! $station) {
            $row->errors[] = "Stasiun \"{$name}\" tidak ditemukan. Tulis persis seperti di sheet Data Stasiun";
        }

        return $station;
    }

    protected function acrossStations(): bool
    {
        return true;
    }
}
