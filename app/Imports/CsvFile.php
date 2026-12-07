<?php

namespace App\Imports;

use League\Csv\Info;
use League\Csv\Reader;

/**
 * Membuka file CSV ekspor Google Sheets / Excel dengan League\Csv.
 * Pemisah (koma, titik koma, tab) dideteksi otomatis, BOM dibuang,
 * dan file non-UTF-8 (ekspor Excel lama) dikonversi dari Windows-1252.
 */
final class CsvFile extends TabularFile
{
    /** @var list<string> */
    public readonly array $headers;

    public readonly string $delimiter;

    private Reader $reader;

    public function __construct(string $path)
    {
        $this->reader = Reader::from($path);
        $this->reader->skipInputBOM();
        $this->reader->skipEmptyRecords();

        $stats = Info::getDelimiterStats($this->reader, [',', ';', "\t"], 20);
        arsort($stats);
        $this->delimiter = (string) array_key_first($stats);
        $this->reader->setDelimiter($this->delimiter);

        $first = null;
        foreach ($this->reader->getRecords() as $record) {
            $first = $record;
            break;
        }
        $this->headers = array_map(fn ($h) => trim(self::utf8((string) $h)), $first ?? []);
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function sourceLabel(): string
    {
        return 'CSV, pemisah '.match ($this->delimiter) {
            ';' => 'titik koma', "\t" => 'tab', default => 'koma'
        };
    }

    /**
     * Baris data (tanpa header) sebagai [nomorBaris => list<string>].
     * Nomor baris dihitung seperti di spreadsheet: header = baris 1.
     *
     * @return \Generator<int, list<string>>
     */
    public function rows(): \Generator
    {
        $isHeader = true;
        foreach ($this->reader->getRecords() as $offset => $record) {
            if ($isHeader) {
                $isHeader = false;

                continue;
            }
            $cells = array_map(fn ($v) => self::utf8((string) $v), array_values($record));
            // Baris yang diawali "#" adalah catatan di template, bukan data.
            if (implode('', array_map('trim', $cells)) === '' || str_starts_with(ltrim($cells[0] ?? ''), '#')) {
                continue;
            }
            yield $offset + 1 => $cells;
        }
    }

    private static function utf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
