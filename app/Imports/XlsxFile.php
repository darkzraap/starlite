<?php

namespace App\Imports;

use SimpleXMLElement;
use ZipArchive;

/**
 * Membaca sheet pertama file Excel (.xlsx) tanpa pustaka tambahan.
 * Baris header dicari otomatis, jadi judul dan catatan di atasnya (seperti di template) dilewati.
 */
final class XlsxFile extends TabularFile
{
    /** Kolom di luar batas ini diabaikan, supaya file aneh tidak menghabiskan memori. */
    private const MAX_COLUMNS = 200;

    /** @var array<int, list<string>> nomor baris => isi sel */
    private array $cells = [];

    private int $headerRow;

    private string $sheetName;

    /** @param list<string> $knownKeys header yang dikenali target (sudah dinormalisasi) */
    public function __construct(string $path, array $knownKeys = [])
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('File bukan Excel .xlsx yang valid.');
        }

        try {
            [$this->sheetName, $sheetPath] = $this->firstSheet($zip);
            $shared = $this->sharedStrings($zip);
            $sheet = $this->xml($zip, $sheetPath);
        } finally {
            $zip->close();
        }

        $last = 0;
        foreach ($sheet->sheetData->row ?? [] as $row) {
            $number = isset($row['r']) ? (int) $row['r'] : $last + 1;
            $last = $number;
            $values = [];
            $next = 0;
            foreach ($row->c as $cell) {
                $index = isset($cell['r']) ? self::columnIndex((string) $cell['r']) : $next;
                $next = $index + 1;
                if ($index < self::MAX_COLUMNS) {
                    $values[$index] = $this->value($cell, $shared);
                }
            }
            $values = array_filter($values, fn (string $v) => $v !== '');
            if ($values === []) {
                continue;
            }
            $dense = array_fill(0, max(array_keys($values)) + 1, '');
            $this->cells[$number] = array_replace($dense, $values);
        }

        $this->headerRow = $this->findHeader($knownKeys);
    }

    public function headers(): array
    {
        return array_map('trim', $this->cells[$this->headerRow] ?? []);
    }

    public function rows(): \Generator
    {
        foreach ($this->cells as $number => $cells) {
            // Baris yang diawali "#" adalah catatan, bukan data.
            if ($number > $this->headerRow && ! str_starts_with(ltrim($cells[0] ?? ''), '#')) {
                yield $number => $cells;
            }
        }
    }

    public function sourceLabel(): string
    {
        return "Excel, sheet {$this->sheetName}, header di baris {$this->headerRow}";
    }

    public function preamble(): array
    {
        $lines = [];
        foreach ($this->cells as $number => $cells) {
            if ($number < $this->headerRow) {
                $lines[] = trim(implode(' ', array_filter($cells)));
            }
        }

        return $lines;
    }

    /** Baris pertama yang memuat setidaknya dua header yang dikenali; bila tidak ada, baris pertama berisi. */
    private function findHeader(array $knownKeys): int
    {
        $needed = min(2, max(1, count($knownKeys)));
        foreach (array_slice($this->cells, 0, 30, true) as $number => $cells) {
            $hits = count(array_intersect(array_map(Column::normalize(...), $cells), $knownKeys));
            if ($hits >= $needed) {
                return $number;
            }
        }

        return (int) (array_key_first($this->cells) ?? 1);
    }

    /** @return array{0: string, 1: string} nama sheet dan lokasinya di dalam zip */
    private function firstSheet(ZipArchive $zip): array
    {
        $sheet = $this->xml($zip, 'xl/workbook.xml')->sheets->sheet[0] ?? null;
        if ($sheet === null) {
            throw new \RuntimeException('File Excel tidak punya sheet.');
        }
        $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $rel) {
            if ((string) $rel['Id'] === $id) {
                $target = (string) $rel['Target'];

                return [(string) $sheet['name'], str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target];
            }
        }

        throw new \RuntimeException('Sheet pertama file Excel tidak ditemukan.');
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->si as $item) {
            $strings[] = $this->text($item);
        }

        return $strings;
    }

    private function value(SimpleXMLElement $cell, array $shared): string
    {
        $raw = (string) $cell->v;

        return trim(match ((string) $cell['t']) {
            's' => $shared[(int) $raw] ?? '',
            'inlineStr' => $this->text($cell->is),
            'b' => $raw === '1' ? 'TRUE' : 'FALSE',
            'e' => '',
            default => $raw,
        });
    }

    /** Teks biasa atau teks berformat (beberapa potongan <r><t>). */
    private function text(SimpleXMLElement $item): string
    {
        if (isset($item->t)) {
            return (string) $item->t;
        }

        $text = '';
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        $xml = $content === false ? false : simplexml_load_string($content, options: LIBXML_NONET | LIBXML_COMPACT);
        if ($xml === false) {
            throw new \RuntimeException("Bagian {$name} di file Excel tidak terbaca.");
        }

        return $xml;
    }

    private static function columnIndex(string $reference): int
    {
        $letters = preg_replace('/\d+/', '', strtoupper($reference));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return max(0, $index - 1);
    }
}
