<?php

namespace App\Imports;

use DOMDocument;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Membaca sheet pertama file Excel (.xlsx) tanpa pustaka tambahan.
 * Baris header dicari otomatis, jadi judul dan catatan di atasnya (seperti di template) dilewati.
 * Baris dibaca satu per satu dari dalam zip, jadi file puluhan ribu baris tidak ditampung utuh di memori.
 */
final class XlsxFile extends TabularFile
{
    /** Kolom di luar batas ini diabaikan, supaya file aneh tidak menghabiskan memori. */
    private const MAX_COLUMNS = 200;

    /** Header dicari di baris berisi sebanyak ini dari atas. */
    private const HEADER_SCAN = 30;

    /** @var array<int, list<string>> nomor baris => isi sel, hanya baris teratas untuk mencari header dan judul */
    private array $cells = [];

    /** @var list<string> */
    private array $shared;

    private int $headerRow;

    private string $sheetName;

    private string $sheetUri;

    /** @param list<string> $knownKeys header yang dikenali target (sudah dinormalisasi) */
    public function __construct(string $path, array $knownKeys = [])
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('File bukan Excel .xlsx yang valid.');
        }

        try {
            [$this->sheetName, $sheetPath] = $this->firstSheet($zip);
            if ($zip->locateName($sheetPath) === false) {
                throw new \RuntimeException('Sheet pertama file Excel tidak ditemukan.');
            }
            $this->shared = $this->sharedStrings($zip);
        } finally {
            $zip->close();
        }

        $this->sheetUri = 'zip://'.str_replace('\\', '/', (string) realpath($path)).'#'.$sheetPath;

        foreach ($this->readRows() as $number => $cells) {
            $this->cells[$number] = $cells;
            if (count($this->cells) >= self::HEADER_SCAN) {
                break;
            }
        }

        $this->headerRow = $this->findHeader($knownKeys);
    }

    public function headers(): array
    {
        return array_map('trim', $this->cells[$this->headerRow] ?? []);
    }

    public function rows(): \Generator
    {
        foreach ($this->readRows() as $number => $cells) {
            // Baris yang diawali "#" adalah catatan, bukan data.
            if ($number > $this->headerRow && ! str_starts_with(ltrim($cells[0] ?? ''), '#')) {
                yield $number => $cells;
            }
        }
    }

    /**
     * Baris berisi di sheet, dibaca berurutan langsung dari dalam zip.
     *
     * @return \Generator<int, list<string>>
     */
    private function readRows(): \Generator
    {
        $reader = new XMLReader;
        if (! @$reader->open($this->sheetUri, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new \RuntimeException('Sheet file Excel tidak terbaca.');
        }

        try {
            $last = 0;
            $document = new DOMDocument;
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }
                $row = simplexml_import_dom($reader->expand($document));
                $number = isset($row['r']) ? (int) $row['r'] : $last + 1;
                $last = $number;
                $values = [];
                $next = 0;
                foreach ($row->c as $cell) {
                    $index = isset($cell['r']) ? self::columnIndex((string) $cell['r']) : $next;
                    $next = $index + 1;
                    if ($index < self::MAX_COLUMNS) {
                        $values[$index] = $this->value($cell, $this->shared);
                    }
                }
                $values = array_filter($values, fn (string $v) => $v !== '');
                if ($values === []) {
                    continue;
                }
                $dense = array_fill(0, max(array_keys($values)) + 1, '');

                yield $number => array_replace($dense, $values);
            }
        } finally {
            $reader->close();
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
        foreach ($this->cells as $number => $cells) {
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
