<?php

namespace App\Support;

use App\Support\XlsxWriter as X;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduhan Excel berisi satu tabel: judul, keterangan, kepala kolom (beku dan bisa difilter), lalu baris data.
 * Dipakai Rekap Akumulasi dan Hitung Gaji. Attendance Harian punya AttendanceExport sendiri karena berisi beberapa sheet.
 */
final class SheetExport
{
    /** Baris kepala kolom. Baris di atasnya judul dan catatan. */
    private const HEADER_ROW = 4;

    /**
     * @param  list<array{0: string, 1: int, 2: float|int}>  $columns  [judul, gaya sel XlsxWriter, lebar]
     * @param  iterable<list<mixed>>  $rows  nilai per kolom, urut sesuai $columns
     */
    public static function download(string $filename, string $sheetName, string $title, string $subtitle, string $note, array $columns, iterable $rows): BinaryFileResponse
    {
        $sheet = [
            [[$title, X::TITLE]],
            [[$subtitle.' · diunduh '.CarbonImmutable::now('Asia/Jakarta')->translatedFormat('d M Y H:i').' WIB', X::NOTE]],
            [[$note, X::NOTE]],
            array_map(fn (array $c) => [$c[0], X::HEADER], $columns),
        ];

        $count = 0;
        foreach ($rows as $values) {
            $sheet[] = array_map(fn ($value, array $c) => [$value === '' ? null : $value, $c[1]], $values, $columns);
            $count++;
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new X)->sheet($sheetName, $sheet, [
            'widths' => array_column($columns, 2),
            'freeze' => self::HEADER_ROW,
            'heights' => [1 => 22, self::HEADER_ROW => 30],
            'filter' => 'A'.self::HEADER_ROW.':'.X::column(count($columns) - 1).(self::HEADER_ROW + max(1, $count)),
        ])->save($path);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Akhiran nama file: waktu unduh, supaya unduhan berulang tidak saling menimpa. */
    public static function stamp(): string
    {
        return 'diunduh-'.CarbonImmutable::now('Asia/Jakarta')->format('Ymd-Hi');
    }
}
