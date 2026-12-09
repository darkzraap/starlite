<?php

namespace App\Imports;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use Illuminate\Database\Eloquent\Model;

/**
 * Data ODP Track untuk satu stasiun: satu baris file = satu port. Data tingkat ODP (ODC, lokasi)
 * boleh diulang di tiap baris atau cukup di salah satunya, asalkan tidak saling bertentangan.
 */
class OdpImport extends ImportTarget
{
    /** Atribut tingkat ODP => nama kolom di file. */
    private const ODP_COLUMNS = [
        'odc' => 'ODC', 'status' => 'Status ODP', 'kota' => 'Kota/Kabupaten', 'kecamatan' => 'Kecamatan',
        'kelurahan' => 'Kelurahan', 'latitude' => 'Latitude', 'longitude' => 'Longitude',
        'keterangan' => 'Keterangan ODP', 'link_maps' => 'Link Maps',
    ];

    /** Penanda di judul template semua stasiun, supaya file itu tidak diimpor ke satu stasiun. */
    public const ALL_STATIONS_MARK = 'Template semua stasiun';

    protected ?Station $station = null;

    /** @var array<int, string> id stasiun => nama */
    protected array $stationNames = [];

    /** @var array<string, int> kode ODP di database => id stasiun */
    private array $odpStation = [];

    /** @var array<string, int> ODC di database => id stasiun */
    private array $odcStation = [];

    /** @var array<string, array{station: int, line: int}> ODC => stasiun pertama yang memakainya di file */
    private array $fileOdc = [];

    /** @var array<string, string> kode ODP di database => ODC */
    private array $storedOdc = [];

    /** @var array<string, array<string, true>> ODC => kode ODP, dari database ditambah isi file */
    private array $members = [];

    /** @var array<string, array{line: int, station: int, values: array<string, mixed>}> ODP yang sudah muncul di file */
    private array $seen = [];

    /** Kolom port yang disimpan di peta $ports, urut sesuai isi tiap entri. */
    /** SN ONT bisa berisi beberapa nomor seri sekaligus, jadi batasnya jauh lebih longgar dari ID Pelanggan. */
    public const MAX_SN_ONT = 10000;

    private const PORT_FIELDS = ['id', 'odp_id', 'port', 'status', 'id_pelanggan', 'sn_ont', 'remark'];

    /** @var array<string, list<mixed>> "KODE|port" => isi port tersimpan (PORT_FIELDS), supaya pencarian tidak satu query per baris */
    private array $ports = [];

    /** @var array<string, Odp>|null ODP tersimpan per kode, dimuat sekali saat menyimpan */
    private ?array $odps = null;

    public function key(): string
    {
        return 'odp';
    }

    public function label(): string
    {
        return 'ODP Track'.($this->station ? " {$this->station->nama}" : '');
    }

    public function sheetName(): string
    {
        return 'ODP';
    }

    public function description(): string
    {
        return 'Port ODP satu stasiun: status port, pelanggan, ONT, dan lokasi ODP.';
    }

    public function needsStation(): bool
    {
        return true;
    }

    public function withStation(Station $station): static
    {
        $this->station = $station;

        return $this;
    }

    public function homeUrl(): string
    {
        return $this->station ? route('odp.show', $this->station) : route('odp.index');
    }

    public function allOrNothing(): bool
    {
        return true;
    }

    /** Template menyimpan ID stasiunnya, supaya file stasiun lain tidak masuk ke stasiun ini. */
    public function checkFile(TabularFile $file): ?string
    {
        $allStations = in_array(Column::normalize('Stasiun'), array_map(Column::normalize(...), $file->headers()), true);
        foreach ($file->preamble() as $line) {
            $allStations = $allStations || str_contains($line, self::ALL_STATIONS_MARK);
        }
        if ($allStations) {
            return 'File ini template semua stasiun (ada kolom Stasiun). Impor lewat halaman ODP Track, bagian "Impor semua stasiun".';
        }

        foreach ($file->preamble() as $line) {
            if (preg_match('/Stasiun ID (\d+)/', $line, $match) && (int) $match[1] !== $this->station?->id) {
                $owner = Station::query()->find((int) $match[1]);

                return 'File ini template untuk stasiun '.($owner->nama ?? 'lain').", bukan {$this->station?->nama}. Impor lewat halaman stasiun yang benar.";
            }
        }

        return null;
    }

    public function columns(): array
    {
        return [
            new Column('No', note: 'Nomor urut, tidak disimpan.'),
            new Column('Kode ODP', required: true, note: 'Unik di seluruh stasiun.'),
            new Column('ODC', required: true, note: 'Satu ODC maksimal '.Odp::MAX_PER_ODC.' ODP.'),
            new Column('Port', required: true, note: 'Angka 1 sampai '.Odp::MAX_PORTS.', tidak boleh dobel dalam satu ODP.'),
            new Column('Status Port', required: true, note: implode(', ', OdpPort::STATUSES).'.'),
            new Column('ID Pelanggan', note: 'Ditulis sebagai teks.'),
            new Column('SN ONT', note: 'Ditulis sebagai teks.'),
            new Column('Remark'),
            new Column('Status ODP'),
            new Column('Kota/Kabupaten'),
            new Column('Kecamatan'),
            new Column('Kelurahan'),
            new Column('Latitude', note: 'Contoh -6.175392. Diisi berpasangan dengan Longitude.'),
            new Column('Longitude', note: 'Contoh 106.827153.'),
            new Column('Keterangan ODP'),
            new Column('Link Maps', note: 'Diawali http atau https. Kalau kosong, dibuat dari koordinat.'),
        ];
    }

    public function previewColumns(): array
    {
        return ['Kode ODP', 'ODC', 'Port', 'Status Port', 'ID Pelanggan', 'SN ONT'];
    }

    public function boot(): void
    {
        $this->stationNames = Station::query()->pluck('nama', 'id')->all();
        $this->odpStation = $this->odcStation = $this->fileOdc = $this->storedOdc = $this->members = $this->seen = $this->ports = [];
        $this->odps = null;

        OdpPort::query()->join('odps', 'odps.id', '=', 'odp_ports.odp_id')
            ->select([...array_map(fn ($field) => "odp_ports.{$field}", self::PORT_FIELDS), 'odps.kode'])->toBase()->cursor()
            ->each(function ($p) {
                $this->ports[$p->kode.'|'.$p->port] = array_map(fn ($field) => $p->{$field}, self::PORT_FIELDS);
            });

        foreach (Odp::query()->get(['kode', 'odc', 'station_id']) as $odp) {
            $this->odpStation[$odp->kode] = $odp->station_id;
            $this->odcStation[$odp->odc] ??= $odp->station_id;
            $this->storedOdc[$odp->kode] = $odp->odc;
            $this->members[$odp->odc][$odp->kode] = true;
        }
    }

    public function parse(RowContext $row): ?array
    {
        $station = $this->stationFor($row);
        $kode = $this->code($row, 'Kode ODP');
        $odc = $this->code($row, 'ODC');

        $port = $row->count('Port', required: true);
        if ($port !== null && ($port < 1 || $port > Odp::MAX_PORTS)) {
            $row->errors[] = 'Port harus 1 sampai '.Odp::MAX_PORTS;
        }

        $values = [
            'odc' => $odc,
            'status' => $row->text('Status ODP', max: 60),
            'kota' => $row->text('Kota/Kabupaten', max: 100),
            'kecamatan' => $row->text('Kecamatan', max: 100),
            'kelurahan' => $row->text('Kelurahan', max: 100),
            'latitude' => $this->coordinate($row, 'Latitude', 90),
            'longitude' => $this->coordinate($row, 'Longitude', 180),
            'keterangan' => $row->text('Keterangan ODP', max: 500),
            'link_maps' => $row->text('Link Maps', max: 500),
        ];

        if (($row->text('Latitude') === null) !== ($row->text('Longitude') === null)) {
            $row->errors[] = 'Latitude dan Longitude harus diisi berpasangan';
        }
        if ($values['link_maps'] !== null && ! preg_match('#^https?://#i', $values['link_maps'])) {
            $row->errors[] = 'Link Maps harus diawali http:// atau https://';
        }

        $status = $this->status($row);
        $customer = $this->identifier($row, 'ID Pelanggan');
        $serial = $this->identifier($row, 'SN ONT', self::MAX_SN_ONT);
        $remark = $row->text('Remark', max: 500);

        if ($kode !== null && $odc !== null && $station !== null) {
            $this->checkOdp($row, $kode, $values, $station);
        }

        if ($row->failed()) {
            return null;
        }

        $this->remember($row->line, $kode, $values, $station);

        if (in_array($status, ['Terisi', 'Isolir'], true) && $customer === null) {
            $row->warnings[] = "Port {$status} tanpa ID Pelanggan";
        }
        if ($status === 'Kosong' && $customer !== null) {
            $row->warnings[] = 'Port Kosong tetapi ID Pelanggan terisi';
        }

        return [
            'kode' => $kode,
            'odp' => $values + ['station_id' => $station->id],
            'port' => ['port' => $port, 'status' => $status, 'id_pelanggan' => $customer, 'sn_ont' => $serial, 'remark' => $remark],
        ];
    }

    public function rowKey(array $attributes): string
    {
        return $attributes['kode'].'|'.$attributes['port']['port'];
    }

    /**
     * Port tersimpan diambil dari peta yang dimuat di boot(), tanpa satu query per baris file.
     * Model berisi nilai tersimpan, jadi port yang isinya tidak berubah tidak ditulis ulang saat disimpan.
     */
    public function findExisting(array $attributes): ?Model
    {
        $stored = $this->ports[$attributes['kode'].'|'.$attributes['port']['port']] ?? null;

        return $stored ? (new OdpPort)->newFromBuilder(array_combine(self::PORT_FIELDS, $stored)) : null;
    }

    public function save(array $attributes, ?Model $existing): void
    {
        $this->odps ??= Odp::query()->get()->keyBy('kode')->all();
        $odp = $this->odps[$attributes['kode']] ??= new Odp(['kode' => $attributes['kode']]);
        // Sel kosong tidak menghapus data ODP yang sudah ada.
        $odp->fill(array_filter($attributes['odp'], fn ($value) => $value !== null))->save();

        // Data port selalu mengikuti file, termasuk yang dikosongkan (mis. setelah dismantle).
        ($existing ?? new OdpPort)->fill($attributes['port'] + ['odp_id' => $odp->id])->save();
    }

    /** Stasiun tujuan baris ini. Impor per stasiun selalu memakai stasiun halamannya. */
    protected function stationFor(RowContext $row): ?Station
    {
        return $this->station;
    }

    /** true: ODP boleh pindah stasiun lewat file (impor semua stasiun, file terbaru yang berlaku). */
    protected function acrossStations(): bool
    {
        return false;
    }

    private function code(RowContext $row, string $column): ?string
    {
        $value = $row->text($column, required: true, max: 60);

        return $value === null ? null : mb_strtoupper($value);
    }

    private function status(RowContext $row): ?string
    {
        $value = $row->text('Status Port', required: true);
        if ($value === null) {
            return null;
        }
        foreach (OdpPort::STATUSES as $status) {
            if (strcasecmp($status, $value) === 0) {
                return $status;
            }
        }
        $row->errors[] = "Status Port \"{$value}\" tidak dikenal. Pilih: ".implode(', ', OdpPort::STATUSES);

        return null;
    }

    private function coordinate(RowContext $row, string $column, int $limit): ?float
    {
        $value = $row->number($column);
        if ($value !== null && abs($value) > $limit) {
            $row->errors[] = "{$column} di luar rentang";

            return null;
        }

        return $value === null ? null : round($value, 7);
    }

    private function identifier(RowContext $row, string $column, int $max = 60): ?string
    {
        $value = $row->text($column, max: $max);
        if ($value !== null && preg_match('/^\d+([.,]\d+)?E\+\d+$/i', $value)) {
            $row->errors[] = "{$column}: angka sudah diubah Excel ({$value}). Format sel sebagai Teks lalu isi ulang";
        }

        return $value;
    }

    /** Cek yang melibatkan baris lain dan stasiun lain. */
    private function checkOdp(RowContext $row, string $kode, array $values, Station $station): void
    {
        $odc = $values['odc'];
        $here = $station->id;
        $nameOf = fn (int $id) => $this->stationNames[$id] ?? 'lain';

        if ($this->acrossStations()) {
            // Isi file yang berlaku: ODP boleh pindah stasiun, asalkan di dalam file sendiri tidak bertentangan.
            if (isset($this->odpStation[$kode]) && $this->odpStation[$kode] !== $here && ! isset($this->seen[$kode])) {
                $row->warnings[] = "ODP {$kode} dipindah dari stasiun {$nameOf($this->odpStation[$kode])} ke {$station->nama}";
            }
            $first = $this->fileOdc[$odc] ?? null;
            if ($first && $first['station'] !== $here) {
                $row->errors[] = "ODC {$odc} sudah dipakai stasiun {$nameOf($first['station'])} di baris {$first['line']}. Satu ODC hanya untuk satu stasiun";
            } elseif (! $first && isset($this->odcStation[$odc]) && $this->odcStation[$odc] !== $here) {
                $row->warnings[] = "ODC {$odc} juga tercatat di stasiun {$nameOf($this->odcStation[$odc])}";
            }
            if (isset($this->seen[$kode]) && $this->seen[$kode]['station'] !== $here) {
                $row->errors[] = "Stasiun berbeda dengan baris {$this->seen[$kode]['line']} untuk ODP {$kode}";
            }
        } else {
            if (isset($this->odpStation[$kode]) && $this->odpStation[$kode] !== $here) {
                $row->errors[] = "Kode ODP {$kode} sudah terdaftar di stasiun ".$nameOf($this->odpStation[$kode]);
            }
            if (isset($this->odcStation[$odc]) && $this->odcStation[$odc] !== $here) {
                $row->errors[] = "ODC {$odc} milik stasiun ".$nameOf($this->odcStation[$odc]);
            }
        }

        $previous = $this->seen[$kode] ?? null;
        if ($previous) {
            foreach (self::ODP_COLUMNS as $attribute => $column) {
                $old = $previous['values'][$attribute];
                if ($old !== null && $values[$attribute] !== null && $old !== $values[$attribute]) {
                    $row->errors[] = "{$column} berbeda dengan baris {$previous['line']} untuk ODP {$kode}";
                }
            }
        }

        if (! isset($this->members[$odc][$kode])) {
            $others = array_diff_key($this->members[$odc] ?? [], [$kode => true]);
            if (count($others) >= Odp::MAX_PER_ODC) {
                $row->errors[] = "ODC {$odc} sudah punya ".Odp::MAX_PER_ODC.' ODP ('.implode(', ', array_keys($others)).')';
            }
        }
    }

    private function remember(int $line, string $kode, array $values, Station $station): void
    {
        $odc = $values['odc'];
        $stored = $this->storedOdc[$kode] ?? null;
        if ($stored !== null && $stored !== $odc) {
            unset($this->members[$stored][$kode]);
        }
        $this->members[$odc][$kode] = true;
        $this->odcStation[$odc] ??= $station->id;
        $this->fileOdc[$odc] ??= ['station' => $station->id, 'line' => $line];

        $merged = $this->seen[$kode]['values'] ?? $values;
        foreach ($values as $attribute => $value) {
            $merged[$attribute] ??= $value;
        }
        $this->seen[$kode] = ['line' => $this->seen[$kode]['line'] ?? $line, 'station' => $station->id, 'values' => $merged];
    }
}
