<?php

namespace App\Imports;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu jenis data yang bisa diimpor, setara dengan satu sheet di spreadsheet lama.
 *
 * Alurnya: parse() mengubah sel menjadi atribut model (kesalahan dicatat di RowContext),
 * key() memberi kunci unik untuk mendeteksi duplikat di dalam file,
 * findExisting() mencari baris yang sudah ada di database, lalu save() menyimpan.
 */
abstract class ImportTarget
{
    abstract public function key(): string;

    abstract public function label(): string;

    /** Nama sheet asal di spreadsheet lama. */
    abstract public function sheetName(): string;

    abstract public function description(): string;

    /** @return list<Column> urutan sama dengan header sheet lama */
    abstract public function columns(): array;

    /** @return list<string> kolom yang ditampilkan di tabel pratinjau */
    abstract public function previewColumns(): array;

    /** @return array<string, mixed>|null atribut model, atau null bila baris gagal */
    abstract public function parse(RowContext $row): ?array;

    /** Kunci unik baris untuk mendeteksi duplikat di dalam satu file. */
    abstract public function rowKey(array $attributes): string;

    abstract public function findExisting(array $attributes): ?Model;

    abstract public function save(array $attributes, ?Model $existing): void;

    /** Catatan urutan impor, mis. "Impor Akun dulu supaya baris tertaut ke akunnya". */
    public function dependencyNote(): ?string
    {
        return null;
    }

    /** Dipanggil sekali sebelum pratinjau atau impor, untuk memuat cache pencarian. */
    public function boot(): void {}

    public function column(string $name): Column
    {
        foreach ($this->columns() as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }
        throw new \InvalidArgumentException("Kolom {$name} tidak dikenal.");
    }
}
