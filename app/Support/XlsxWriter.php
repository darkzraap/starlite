<?php

namespace App\Support;

use ZipArchive;

/**
 * Penulis file .xlsx tanpa pustaka tambahan: teks, angka, gaya tetap, lebar kolom,
 * baris beku, filter, dan validasi isian. Cukup untuk template impor.
 */
final class XlsxWriter
{
    public const PLAIN = 0;

    public const TITLE = 1;

    public const NOTE = 2;

    public const HEADER = 3;

    public const HEADER_REQUIRED = 4;

    public const CELL = 5;

    /** Sel berformat Teks, supaya nomor panjang tidak diubah Excel. */
    public const CELL_TEXT = 6;

    /** Baris yang ditandai, mis. stasiun milik template ini. */
    public const CELL_MARKED = 7;

    public const LABEL = 8;

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @var list<array{name: string, rows: iterable<list<mixed>>, options: array<string, mixed>}> */
    private array $sheets = [];

    /**
     * @param  iterable<list<mixed>>  $rows  baris berurutan mulai baris 1; boleh generator supaya data besar tidak ditampung di memori.
     *                                       Sel berupa string|int|float|null, atau [nilai, gaya].
     * @param  array{widths?: list<float>, freeze?: int, filter?: string, heights?: array<int, float>, validations?: list<array<string, mixed>>}  $options
     */
    public function sheet(string $name, iterable $rows, array $options = []): self
    {
        $this->sheets[] = ['name' => $name, 'rows' => $rows, 'options' => $options];

        return $this;
    }

    public function save(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("File {$path} tidak bisa ditulis.");
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        // Isi sheet ditulis ke file sementara sedikit demi sedikit, bukan disusun jadi satu string besar.
        $parts = [];
        try {
            foreach ($this->sheets as $i => $sheet) {
                $parts[] = $part = tempnam(sys_get_temp_dir(), 'xlsx');
                $this->worksheet($part, $sheet['rows'], $sheet['options']);
                $zip->addFile($part, 'xl/worksheets/sheet'.($i + 1).'.xml');
            }
            $zip->close();
        } finally {
            foreach ($parts as $part) {
                @unlink($part);
            }
        }
    }

    /** Huruf kolom dari indeks mulai 0: 0 => A, 26 => AA. */
    public static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    private function contentTypes(): string
    {
        $sheets = '';
        foreach (array_keys($this->sheets) as $i) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet'.($i + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheets.'</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        $names = '';
        foreach ($this->sheets as $i => $sheet) {
            $sheets .= '<sheet name="'.self::escape($sheet['name']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
            if ($filter = $sheet['options']['filter'] ?? null) {
                $range = preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $filter);
                $quoted = "'".str_replace("'", "''", $sheet['name'])."'";
                $names .= '<definedName name="_xlnm._FilterDatabase" localSheetId="'.$i.'" hidden="1">'.self::escape("{$quoted}!{$range}").'</definedName>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheets>'.$sheets.'</sheets>'
            .($names ? "<definedNames>{$names}</definedNames>" : '').'</workbook>';
    }

    private function workbookRels(): string
    {
        $rels = '';
        foreach (array_keys($this->sheets) as $i) {
            $rels .= '<Relationship Id="rId'.($i + 1).'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.($i + 1).'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.(count($this->sheets) + 1).'" Type="'.self::REL.'/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    /** Warna mengikuti token DESIGN.md: tinta untuk kepala kolom, biru langit untuk kolom wajib. */
    private function styles(): string
    {
        $font = fn (string $size, string $color, bool $bold = false) => '<font>'.($bold ? '<b/>' : '')."<sz val=\"{$size}\"/><color rgb=\"FF{$color}\"/><name val=\"Calibri\"/><family val=\"2\"/></font>";
        $fill = fn (string $color) => "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"FF{$color}\"/><bgColor indexed=\"64\"/></patternFill></fill>";
        $side = fn (string $name) => "<{$name} style=\"thin\"><color rgb=\"FFCBD5E1\"/></{$name}>";
        $xf = fn (int $font, int $fill, int $border, string $extra = '', int $format = 0) => "<xf numFmtId=\"{$format}\" fontId=\"{$font}\" fillId=\"{$fill}\" borderId=\"{$border}\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\""
            .($format ? ' applyNumberFormat="1"' : '').($extra ? " applyAlignment=\"1\">{$extra}</xf>" : '/>');
        $center = '<alignment horizontal="center" vertical="center" wrapText="1"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="'.self::MAIN.'">'
            .'<fonts count="5">'.$font('11', '334155').$font('14', '0F172A', true).$font('10', '64748B').$font('11', 'FFFFFF', true).$font('11', '0F172A', true).'</fonts>'
            .'<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'.$fill('0F172A').$fill('0284C7').$fill('E0F2FE').'</fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>'.$side('left').$side('right').$side('top').$side('bottom').'<diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="9">'
            .$xf(0, 0, 0).$xf(1, 0, 0).$xf(2, 0, 0)
            .$xf(3, 2, 1, $center).$xf(3, 3, 1, $center)
            .$xf(0, 0, 1, '<alignment vertical="top"/>').$xf(0, 0, 1, '<alignment vertical="top"/>', 49)
            .$xf(4, 4, 1).$xf(4, 0, 0)
            .'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function worksheet(string $path, iterable $rows, array $options): void
    {
        $out = fopen($path, 'wb');
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'">';

        $xml .= '<sheetViews><sheetView workbookViewId="0" zoomScale="100">';
        if ($freeze = $options['freeze'] ?? 0) {
            $top = 'A'.($freeze + 1);
            $xml .= "<pane ySplit=\"{$freeze}\" topLeftCell=\"{$top}\" activePane=\"bottomLeft\" state=\"frozen\"/><selection pane=\"bottomLeft\" activeCell=\"{$top}\" sqref=\"{$top}\"/>";
        }
        $xml .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';

        if ($widths = $options['widths'] ?? []) {
            $xml .= '<cols>';
            foreach ($widths as $i => $width) {
                $xml .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        $number = 0;
        foreach ($rows as $cells) {
            $number++;
            $height = $options['heights'][$number] ?? null;
            $xml .= "<row r=\"{$number}\"".($height ? " ht=\"{$height}\" customHeight=\"1\"" : '').'>';
            foreach ($cells as $c => $cell) {
                [$value, $style] = is_array($cell) ? $cell + [null, self::PLAIN] : [$cell, self::PLAIN];
                if ($value === null && $style === self::PLAIN) {
                    continue;
                }
                $ref = self::column($c).$number;
                $xml .= match (true) {
                    $value === null || $value === '' => "<c r=\"{$ref}\" s=\"{$style}\"/>",
                    is_int($value) || is_float($value) => "<c r=\"{$ref}\" s=\"{$style}\"><v>{$value}</v></c>",
                    default => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::escape((string) $value).'</t></is></c>',
                };
            }
            $xml .= '</row>';
            if (strlen($xml) > 65536) {
                fwrite($out, $xml);
                $xml = '';
            }
        }
        $xml .= '</sheetData>';

        if ($filter = $options['filter'] ?? null) {
            $xml .= "<autoFilter ref=\"{$filter}\"/>";
        }

        if ($validations = $options['validations'] ?? []) {
            $xml .= '<dataValidations count="'.count($validations).'">';
            foreach ($validations as $v) {
                $attributes = 'allowBlank="1" showInputMessage="1" showErrorMessage="1" errorTitle="Isian tidak sesuai" error="'.self::escape($v['error']).'" sqref="'.$v['ref'].'"';
                $xml .= match (true) {
                    isset($v['list']) => "<dataValidation type=\"list\" {$attributes}><formula1>\"".self::escape(implode(',', $v['list'])).'"</formula1></dataValidation>',
                    default => "<dataValidation type=\"{$v['type']}\" operator=\"between\" {$attributes}><formula1>{$v['min']}</formula1><formula2>{$v['max']}</formula2></dataValidation>",
                };
            }
            $xml .= '</dataValidations>';
        }

        fwrite($out, $xml.'<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>');
        fclose($out);
    }

    private static function escape(string $value): string
    {
        // Karakter kontrol tidak sah di XML dan membuat Excel menolak file.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
