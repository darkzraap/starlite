<?php

namespace App\Support;

use App\Imports\OdpImport;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use App\Support\XlsxWriter as X;
use Carbon\CarbonImmutable;

/**
 * Template Excel ODP Track untuk satu stasiun, berisi data yang sudah tersimpan supaya bisa langsung diedit.
 * Sheet 1 untuk diisi, sheet 2 referensi data stasiun, sheet 3 panduan kolom.
 */
final class OdpTemplate
{
    /** Baris header di sheet ODP. Baris di atasnya judul dan catatan. */
    private const HEADER_ROW = 6;

    /** Baris kosong siap isi di bawah data yang sudah ada. */
    public const BLANK_ROWS = 300;

    /** Kolom yang diformat Teks supaya nomor panjang dan kode tidak diubah Excel. */
    private const TEXT_COLUMNS = ['Kode ODP', 'ODC', 'ID Pelanggan', 'SN ONT'];

    private const WIDTHS = [6, 16, 13, 7, 14, 18, 18, 22, 14, 18, 16, 16, 13, 13, 24, 30];

    /** @param  int  $blankRows  0 untuk ekspor: hanya data yang tersimpan. */
    public function save(Station $station, string $path, int $blankRows = self::BLANK_ROWS): void
    {
        $columns = (new OdpImport)->withStation($station)->columns();

        (new X)
            ->sheet('ODP', $this->odpSheet($station, $columns, $blankRows), $this->odpOptions($station, count($columns), $blankRows))
            ->sheet('Data Stasiun', $this->stationSheet($station), ['widths' => [12, 32, 20, 12, 12], 'freeze' => 4, 'filter' => 'A4:E4'])
            ->sheet('Panduan', $this->guideSheet($columns), ['widths' => [18, 10, 70]])
            ->save($path);
    }

    public static function filename(Station $station, bool $export = false): string
    {
        return ($export ? 'export-odp-' : 'template-odp-').str($station->nama)->slug()
            .($export ? '-'.CarbonImmutable::now('Asia/Jakarta')->format('Ymd-Hi') : '').'.xlsx';
    }

    private function odpSheet(Station $station, array $columns, int $blankRows): array
    {
        $rows = [
            [['ODP Track · '.$station->nama, X::TITLE]],
            [["Stasiun ID {$station->id} · {$station->kota} · diunduh ".CarbonImmutable::now('Asia/Jakarta')->translatedFormat('d M Y H:i'), X::NOTE]],
            [['Isi mulai baris '.(self::HEADER_ROW + 1).', satu baris untuk satu port. Kolom biru wajib diisi. Lihat sheet Panduan untuk aturan tiap kolom.', X::NOTE]],
            [['Satu ODC maksimal '.Odp::MAX_PER_ODC.' ODP · port 1 sampai '.Odp::MAX_PORTS.' · kalau ada satu baris salah, seluruh file ditolak.', X::NOTE]],
            [],
            array_map(fn ($c) => [$c->name, $c->required ? X::HEADER_REQUIRED : X::HEADER], $columns),
        ];

        $names = array_map(fn ($c) => $c->name, $columns);
        $styles = array_map(fn ($name) => in_array($name, self::TEXT_COLUMNS, true) ? X::CELL_TEXT : X::CELL, $names);

        $existing = OdpPort::query()->with('odp')
            ->whereHas('odp', fn ($q) => $q->where('station_id', $station->id))
            ->get()
            ->sortBy(fn (OdpPort $p) => [$p->odp->odc, $p->odp->kode, $p->port])
            ->values();

        foreach ($existing as $i => $port) {
            $odp = $port->odp;
            $values = [
                $i + 1, $odp->kode, $odp->odc, $port->port, $port->status, $port->id_pelanggan, $port->sn_ont, $port->remark,
                $odp->status, $odp->kota, $odp->kecamatan, $odp->kelurahan, $odp->latitude, $odp->longitude, $odp->keterangan, $odp->link_maps,
            ];
            $rows[] = array_map(fn ($value, $style) => [$value, $style], $values, $styles);
        }
        for ($i = 0; $i < $blankRows; $i++) {
            $rows[] = array_map(fn ($style) => [null, $style], $styles);
        }

        return $rows;
    }

    private function odpOptions(Station $station, int $width, int $blankRows): array
    {
        $first = self::HEADER_ROW + 1;
        $saved = OdpPort::query()->whereHas('odp', fn ($q) => $q->where('station_id', $station->id))->count();
        $last = max($first, $first + $saved + $blankRows - 1);
        $column = fn (int $i) => X::column($i).$first.':'.X::column($i).$last;

        return [
            'widths' => self::WIDTHS,
            'freeze' => self::HEADER_ROW,
            'heights' => [1 => 22, self::HEADER_ROW => 30],
            'filter' => 'A'.self::HEADER_ROW.':'.X::column($width - 1).$last,
            'validations' => [
                ['ref' => $column(3), 'type' => 'whole', 'min' => 1, 'max' => Odp::MAX_PORTS, 'error' => 'Port harus angka 1 sampai '.Odp::MAX_PORTS.'.'],
                ['ref' => $column(4), 'list' => OdpPort::STATUSES, 'error' => 'Pilih Status Port dari daftar.'],
                ['ref' => $column(12), 'type' => 'decimal', 'min' => -90, 'max' => 90, 'error' => 'Latitude harus angka -90 sampai 90, pakai titik sebagai desimal.'],
                ['ref' => $column(13), 'type' => 'decimal', 'min' => -180, 'max' => 180, 'error' => 'Longitude harus angka -180 sampai 180, pakai titik sebagai desimal.'],
            ],
        ];
    }

    private function stationSheet(Station $current): array
    {
        $odps = Odp::query()->selectRaw('station_id, COUNT(*) as total')->groupBy('station_id')->pluck('total', 'station_id');
        $ports = OdpPort::query()->join('odps', 'odps.id', '=', 'odp_ports.odp_id')
            ->selectRaw('odps.station_id, COUNT(*) as total')->groupBy('odps.station_id')->pluck('total', 'station_id');

        $rows = [
            [['Data Stasiun', X::TITLE]],
            [['Referensi dari database STARLITE, hanya untuk dibaca. Stasiun template ini diberi warna biru.', X::NOTE]],
            [],
            array_map(fn ($h) => [$h, X::HEADER], ['ID', 'Nama Stasiun', 'Kota', 'Jumlah ODP', 'Jumlah port']),
        ];

        foreach (Station::query()->orderBy('kota')->orderBy('nama')->get() as $station) {
            $style = $station->is($current) ? X::CELL_MARKED : X::CELL;
            $values = [$station->id, $station->nama, $station->kota, (int) ($odps[$station->id] ?? 0), (int) ($ports[$station->id] ?? 0)];
            $rows[] = array_map(fn ($value) => [$value, $style], $values);
        }

        return $rows;
    }

    private function guideSheet(array $columns): array
    {
        $rows = [
            [['Panduan pengisian', X::TITLE]],
            [],
            array_map(fn ($h) => [$h, X::HEADER], ['Kolom', 'Wajib', 'Aturan']),
        ];
        foreach ($columns as $column) {
            $rows[] = [[$column->name, X::CELL], [$column->required ? 'Ya' : '', X::CELL], [$column->note ?: '-', X::CELL]];
        }

        $rules = [
            'Satu baris untuk satu port. Data ODP (ODC, lokasi, keterangan) boleh diulang di setiap port, asalkan isinya sama.',
            'Kode ODP dan Port yang sudah ada akan diperbarui, bukan ditambah dobel.',
            'Sel lokasi ODP yang dikosongkan tidak menghapus data lama. Data port selalu mengikuti isi file.',
            'Kode ODP dan ODC tidak boleh dipakai di stasiun lain.',
            'File ini hanya bisa diimpor di halaman stasiunnya sendiri.',
            'Kalau ada satu baris yang salah, seluruh file ditolak. Pratinjau menunjukkan baris dan alasannya.',
            'Baris yang kolom pertamanya diawali tanda # tidak ikut diimpor.',
        ];
        $rows[] = [];
        $rows[] = [['Aturan umum', X::LABEL]];
        foreach ($rules as $rule) {
            $rows[] = [['· '.$rule, X::PLAIN]];
        }

        return $rows;
    }
}
