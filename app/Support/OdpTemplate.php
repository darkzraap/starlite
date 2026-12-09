<?php

namespace App\Support;

use App\Imports\Column;
use App\Imports\OdpAllStationsImport;
use App\Imports\OdpImport;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use App\Support\XlsxWriter as X;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Template Excel ODP Track untuk satu stasiun, atau semua stasiun dalam satu file (dengan kolom Stasiun).
 * Berisi data yang sudah tersimpan supaya bisa langsung diedit.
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

    /** Lebar kolom menurut nama header. */
    private const WIDTHS = [
        'No' => 6, 'Stasiun' => 22, 'Kode ODP' => 16, 'ODC' => 13, 'Port' => 7, 'Status Port' => 14, 'ID Pelanggan' => 18,
        'SN ONT' => 18, 'Remark' => 22, 'Status ODP' => 14, 'Kota/Kabupaten' => 18, 'Kecamatan' => 16, 'Kelurahan' => 16,
        'Latitude' => 13, 'Longitude' => 13, 'Keterangan ODP' => 24, 'Link Maps' => 30,
    ];

    /**
     * @param  Station|null  $station  null: semua stasiun dalam satu file
     * @param  int  $blankRows  0 untuk ekspor: hanya data yang tersimpan.
     */
    public function save(?Station $station, string $path, int $blankRows = self::BLANK_ROWS): void
    {
        $columns = $station ? (new OdpImport)->withStation($station)->columns() : (new OdpAllStationsImport)->columns();
        $names = array_map(fn (Column $c) => $c->name, $columns);

        (new X)
            ->sheet('ODP', $this->odpSheet($station, $columns, $blankRows), $this->odpOptions($station, $names, $blankRows))
            ->sheet('Data Stasiun', $this->stationSheet($station), ['widths' => [12, 32, 20, 12, 12], 'freeze' => 4, 'filter' => 'A4:E4'])
            ->sheet('Panduan', $this->guideSheet($columns, $station === null), ['widths' => [18, 10, 70]])
            ->save($path);
    }

    public static function filename(?Station $station, bool $export = false): string
    {
        return ($export ? 'export-odp-' : 'template-odp-').($station ? str($station->nama)->slug() : 'semua-stasiun')
            .($export || ! $station ? '-'.CarbonImmutable::now('Asia/Jakarta')->format('Ymd-Hi') : '').'.xlsx';
    }

    /** @return \Generator<int, list<array{0: mixed, 1: int}>> baris dibuat satu per satu, supaya puluhan ribu port tidak ditampung di memori */
    private function odpSheet(?Station $station, array $columns, int $blankRows): \Generator
    {
        $now = CarbonImmutable::now('Asia/Jakarta')->translatedFormat('d M Y H:i');
        $all = $station === null;

        yield [['ODP Track · '.($all ? 'Semua stasiun' : $station->nama), X::TITLE]];
        yield [[$all
            ? OdpImport::ALL_STATIONS_MARK.' · '.Station::query()->count()." stasiun · diunduh {$now}"
            : "Stasiun ID {$station->id} · {$station->kota} · diunduh {$now}", X::NOTE]];
        yield [['Isi mulai baris '.(self::HEADER_ROW + 1).', satu baris untuk satu port.'.($all ? ' Kolom Stasiun menentukan stasiun tiap ODP.' : '').' Kolom biru wajib diisi. Lihat sheet Panduan untuk aturan tiap kolom.', X::NOTE]];
        yield [['Satu ODC maksimal '.Odp::MAX_PER_ODC.' ODP · port 1 sampai '.Odp::MAX_PORTS.' · kalau ada satu baris salah, seluruh file ditolak.', X::NOTE]];
        yield [];
        yield array_map(fn ($c) => [$c->name, $c->required ? X::HEADER_REQUIRED : X::HEADER], $columns);

        $styles = array_map(fn ($c) => in_array($c->name, self::TEXT_COLUMNS, true) ? X::CELL_TEXT : X::CELL, $columns);

        $ports = $this->portQuery($station)
            ->join('stations', 'stations.id', '=', 'odps.station_id')
            ->orderBy('stations.nama')->orderBy('odps.odc')->orderBy('odps.kode')->orderBy('odp_ports.port')
            ->select([
                'stations.nama as stasiun', 'odps.kode', 'odps.odc', 'odp_ports.port', 'odp_ports.status as status_port', 'odp_ports.id_pelanggan',
                'odp_ports.sn_ont', 'odp_ports.remark', 'odps.status as status_odp', 'odps.kota', 'odps.kecamatan', 'odps.kelurahan',
                'odps.latitude', 'odps.longitude', 'odps.keterangan', 'odps.link_maps',
            ])
            ->toBase()
            ->cursor();

        $number = 0;
        foreach ($ports as $p) {
            $values = [
                ++$number, ...($all ? [$p->stasiun] : []), $p->kode, $p->odc, (int) $p->port, $p->status_port, $p->id_pelanggan, $p->sn_ont, $p->remark,
                $p->status_odp, $p->kota, $p->kecamatan, $p->kelurahan,
                $p->latitude === null ? null : (float) $p->latitude, $p->longitude === null ? null : (float) $p->longitude,
                $p->keterangan, $p->link_maps,
            ];

            yield array_map(fn ($value, $style) => [$value, $style], $values, $styles);
        }
        for ($i = 0; $i < $blankRows; $i++) {
            yield array_map(fn ($style) => [null, $style], $styles);
        }
    }

    /** @param  list<string>  $names  header kolom, berurutan */
    private function odpOptions(?Station $station, array $names, int $blankRows): array
    {
        $first = self::HEADER_ROW + 1;
        $last = max($first, $first + $this->portQuery($station)->count() + $blankRows - 1);
        $column = function (string $name) use ($names, $first, $last) {
            $letter = X::column((int) array_search($name, $names, true));

            return "{$letter}{$first}:{$letter}{$last}";
        };

        return [
            'widths' => array_map(fn ($name) => self::WIDTHS[$name] ?? 14, $names),
            'freeze' => self::HEADER_ROW,
            'heights' => [1 => 22, self::HEADER_ROW => 30],
            'filter' => 'A'.self::HEADER_ROW.':'.X::column(count($names) - 1).$last,
            'validations' => [
                ['ref' => $column('Port'), 'type' => 'whole', 'min' => 1, 'max' => Odp::MAX_PORTS, 'error' => 'Port harus angka 1 sampai '.Odp::MAX_PORTS.'.'],
                ['ref' => $column('Status Port'), 'list' => OdpPort::STATUSES, 'error' => 'Pilih Status Port dari daftar.'],
                ['ref' => $column('Latitude'), 'type' => 'decimal', 'min' => -90, 'max' => 90, 'error' => 'Latitude harus angka -90 sampai 90, pakai titik sebagai desimal.'],
                ['ref' => $column('Longitude'), 'type' => 'decimal', 'min' => -180, 'max' => 180, 'error' => 'Longitude harus angka -180 sampai 180, pakai titik sebagai desimal.'],
            ],
        ];
    }

    /** @return Builder<OdpPort> */
    private function portQuery(?Station $station)
    {
        return OdpPort::query()->join('odps', 'odps.id', '=', 'odp_ports.odp_id')
            ->when($station, fn ($q) => $q->where('odps.station_id', $station->id));
    }

    private function stationSheet(?Station $current): array
    {
        $odps = Odp::query()->selectRaw('station_id, COUNT(*) as total')->groupBy('station_id')->pluck('total', 'station_id');
        $ports = OdpPort::query()->join('odps', 'odps.id', '=', 'odp_ports.odp_id')
            ->selectRaw('odps.station_id, COUNT(*) as total')->groupBy('odps.station_id')->pluck('total', 'station_id');

        $rows = [
            [['Data Stasiun', X::TITLE]],
            [[$current
                ? 'Referensi dari database STARLITE, hanya untuk dibaca. Stasiun template ini diberi warna biru.'
                : 'Referensi dari database STARLITE, hanya untuk dibaca. Isi kolom Stasiun di sheet ODP dengan Nama Stasiun di sini.', X::NOTE]],
            [],
            array_map(fn ($h) => [$h, X::HEADER], ['ID', 'Nama Stasiun', 'Kota', 'Jumlah ODP', 'Jumlah port']),
        ];

        foreach (Station::query()->orderBy('kota')->orderBy('nama')->get() as $station) {
            $style = $current && $station->is($current) ? X::CELL_MARKED : X::CELL;
            $values = [$station->id, $station->nama, $station->kota, (int) ($odps[$station->id] ?? 0), (int) ($ports[$station->id] ?? 0)];
            $rows[] = array_map(fn ($value) => [$value, $style], $values);
        }

        return $rows;
    }

    private function guideSheet(array $columns, bool $allStations): array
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
            ...($allStations ? [
                'Kolom Stasiun menentukan stasiun ODP. Kalau stasiunnya diganti, ODP dipindah ke stasiun itu (isi file terbaru yang berlaku).',
                'Satu ODC hanya untuk satu stasiun di dalam file.',
                'File ini diimpor di halaman ODP Track, bagian Impor semua stasiun. Template satu stasiun tetap diimpor di halaman stasiunnya.',
            ] : [
                'Kode ODP dan ODC tidak boleh dipakai di stasiun lain.',
                'File ini hanya bisa diimpor di halaman stasiunnya sendiri.',
            ]),
            'Port yang tidak ada di file tidak dihapus. Pakai tombol Hapus semua dulu kalau ingin isi database sama persis dengan file.',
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
