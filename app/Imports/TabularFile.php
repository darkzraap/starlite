<?php

namespace App\Imports;

/** File yang bisa diimpor: CSV, atau Excel (.xlsx) sheet pertama. */
abstract class TabularFile
{
    /** @return list<string> */
    abstract public function headers(): array;

    /**
     * Baris data di bawah header, [nomor baris seperti di spreadsheet => list<string>].
     *
     * @return \Generator<int, list<string>>
     */
    abstract public function rows(): \Generator;

    /** Keterangan sumber untuk pratinjau, mis. "CSV, pemisah koma". */
    abstract public function sourceLabel(): string;

    /** @return list<string> teks di atas baris header (judul dan catatan template) */
    public function preamble(): array
    {
        return [];
    }

    public static function open(string $path, ImportTarget $target): self
    {
        if (str_ends_with(strtolower($path), '.xlsx')) {
            $keys = array_merge(...array_map(fn (Column $column) => $column->keys(), $target->columns()));

            return new XlsxFile($path, $keys);
        }

        return new CsvFile($path);
    }
}
