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

    private ?Station $station = null;

    /** @var array<int, string> id stasiun => nama */
    private array $stationNames = [];

    /** @var array<string, int> kode ODP di database => id stasiun */
    private array $odpStation = [];

    /** @var array<string, int> ODC di database => id stasiun */
    private array $odcStation = [];

    /** @var array<string, string> kode ODP di database => ODC */
    private array $storedOdc = [];

    /** @var array<string, array<string, true>> ODC => kode ODP, dari database ditambah isi file */
    private array $members = [];

    /** @var array<string, array{line: int, values: array<string, mixed>}> ODP yang sudah muncul di file */
    private array $seen = [];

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
        $this->odpStation = $this->odcStation = $this->storedOdc = $this->members = $this->seen = [];

        foreach (Odp::query()->get(['kode', 'odc', 'station_id']) as $odp) {
            $this->odpStation[$odp->kode] = $odp->station_id;
            $this->odcStation[$odp->odc] ??= $odp->station_id;
            $this->storedOdc[$odp->kode] = $odp->odc;
            $this->members[$odp->odc][$odp->kode] = true;
        }
    }

    public function parse(RowContext $row): ?array
    {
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
        $serial = $this->identifier($row, 'SN ONT');
        $remark = $row->text('Remark', max: 500);

        if ($kode !== null && $odc !== null) {
            $this->checkOdp($row, $kode, $values);
        }

        if ($row->failed()) {
            return null;
        }

        $this->remember($row->line, $kode, $values);

        if (in_array($status, ['Terisi', 'Isolir'], true) && $customer === null) {
            $row->warnings[] = "Port {$status} tanpa ID Pelanggan";
        }
        if ($status === 'Kosong' && $customer !== null) {
            $row->warnings[] = 'Port Kosong tetapi ID Pelanggan terisi';
        }

        return [
            'kode' => $kode,
            'odp' => $values + ['station_id' => $this->station->id],
            'port' => ['port' => $port, 'status' => $status, 'id_pelanggan' => $customer, 'sn_ont' => $serial, 'remark' => $remark],
        ];
    }

    public function rowKey(array $attributes): string
    {
        return $attributes['kode'].'|'.$attributes['port']['port'];
    }

    public function findExisting(array $attributes): ?Model
    {
        return OdpPort::query()
            ->where('port', $attributes['port']['port'])
            ->whereHas('odp', fn ($q) => $q->where('kode', $attributes['kode']))
            ->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        $odp = Odp::query()->firstOrNew(['kode' => $attributes['kode']]);
        // Sel kosong tidak menghapus data ODP yang sudah ada.
        $odp->fill(array_filter($attributes['odp'], fn ($value) => $value !== null))->save();

        // Data port selalu mengikuti file, termasuk yang dikosongkan (mis. setelah dismantle).
        ($existing ?? new OdpPort)->fill($attributes['port'] + ['odp_id' => $odp->id])->save();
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

    private function identifier(RowContext $row, string $column): ?string
    {
        $value = $row->text($column, max: 60);
        if ($value !== null && preg_match('/^\d+([.,]\d+)?E\+\d+$/i', $value)) {
            $row->errors[] = "{$column}: angka sudah diubah Excel ({$value}). Format sel sebagai Teks lalu isi ulang";
        }

        return $value;
    }

    /** Cek yang melibatkan baris lain dan stasiun lain. */
    private function checkOdp(RowContext $row, string $kode, array $values): void
    {
        $odc = $values['odc'];
        $here = $this->station->id;

        if (isset($this->odpStation[$kode]) && $this->odpStation[$kode] !== $here) {
            $row->errors[] = "Kode ODP {$kode} sudah terdaftar di stasiun ".($this->stationNames[$this->odpStation[$kode]] ?? 'lain');
        }
        if (isset($this->odcStation[$odc]) && $this->odcStation[$odc] !== $here) {
            $row->errors[] = "ODC {$odc} milik stasiun ".($this->stationNames[$this->odcStation[$odc]] ?? 'lain');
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

    private function remember(int $line, string $kode, array $values): void
    {
        $odc = $values['odc'];
        $stored = $this->storedOdc[$kode] ?? null;
        if ($stored !== null && $stored !== $odc) {
            unset($this->members[$stored][$kode]);
        }
        $this->members[$odc][$kode] = true;
        $this->odcStation[$odc] ??= $this->station->id;

        $merged = $this->seen[$kode]['values'] ?? $values;
        foreach ($values as $attribute => $value) {
            $merged[$attribute] ??= $value;
        }
        $this->seen[$kode] = ['line' => $this->seen[$kode]['line'] ?? $line, 'values' => $merged];
    }
}
