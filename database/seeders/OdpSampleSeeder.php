<?php

namespace Database\Seeders;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh ODP Track untuk semua stasiun, hanya untuk mencoba tampilan (tabel, ODP Maps, ekspor).
 * Tidak dipanggil DatabaseSeeder. Jalankan: php artisan db:seed --class=OdpSampleSeeder
 * Aman dijalankan ulang: data contoh lama (ditandai lewat Keterangan ODP) dihapus dulu, data asli tidak disentuh.
 */
class OdpSampleSeeder extends Seeder
{
    public const MARKER = 'Data contoh seeder';

    /** Total port data contoh, dibagi bergiliran ke semua stasiun. */
    public const TARGET_PORTS = 10000;

    /** Titik tengah kira-kira tiap kota. Kota yang tidak ada di daftar memakai titik tengah Pulau Jawa. */
    private const CITY_CENTERS = [
        'Malang' => [-7.9666, 112.6326], 'Mojokerto' => [-7.4722, 112.4338], 'Nganjuk' => [-7.6051, 111.9035],
        'Probolinggo' => [-7.7543, 113.2159], 'Semarang' => [-6.9667, 110.4167], 'Sidoarjo' => [-7.4478, 112.7183],
        'Sragen' => [-7.4302, 111.0219], 'Sukoharjo' => [-7.6808, 110.8410], 'Surabaya' => [-7.2575, 112.7521],
        'Tasikmalaya' => [-7.3274, 108.2207], 'Tulungagung' => [-8.0657, 111.9025], 'Bandung' => [-6.9175, 107.6191],
        'Jombang' => [-7.5460, 112.2332], 'Karanganyar' => [-7.5961, 110.9508], 'Kediri' => [-7.8480, 112.0178],
        'Lumajang' => [-8.1335, 113.2249], 'Banjar' => [-7.3707, 108.5342], 'Blitar' => [-8.0983, 112.1681],
    ];

    private const FALLBACK_CENTER = [-7.3, 110.0];

    /** Bagian ODP tanpa koordinat, supaya angka "Tanpa koordinat" juga terisi. */
    private const UNLOCATED_PERCENT = 15;

    public function run(): void
    {
        $stations = Station::query()->orderBy('id')->get();
        if ($stations->isEmpty()) {
            $this->command?->warn('Belum ada stasiun. Tambahkan stasiun dulu, lalu jalankan seeder ini lagi.');

            return;
        }

        mt_srand(2026);

        DB::transaction(function () use ($stations) {
            OdpPort::query()->whereHas('odp', fn ($q) => $q->where('keterangan', self::MARKER))->delete();
            Odp::query()->where('keterangan', self::MARKER)->delete();

            // Stasiun diisi bergiliran satu ODC sekali jalan, sampai total port tepat TARGET_PORTS.
            $centers = $stations->mapWithKeys(fn (Station $s) => [$s->id => $this->stationCenter($s)]);
            $odcNumber = [];
            $remaining = self::TARGET_PORTS;
            while ($remaining > 0) {
                foreach ($stations as $station) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $odcNumber[$station->id] = ($odcNumber[$station->id] ?? 0) + 1;
                    $remaining -= $this->seedOdc($station, $centers[$station->id], $odcNumber[$station->id], $remaining);
                }
            }
        });

        $this->command?->info(sprintf(
            'Data contoh: %d ODP dan %d port di %d stasiun.',
            Odp::query()->where('keterangan', self::MARKER)->count(),
            OdpPort::query()->whereHas('odp', fn ($q) => $q->where('keterangan', self::MARKER))->count(),
            $stations->count(),
        ));
    }

    /** @return array{0: float, 1: float} */
    private function stationCenter(Station $station): array
    {
        [$lat, $lng] = self::CITY_CENTERS[$station->kota] ?? self::FALLBACK_CENTER;

        // Stasiun di kota yang sama digeser sedikit supaya titiknya tidak menumpuk.
        return [$lat + $this->jitter(0.03), $lng + $this->jitter(0.03)];
    }

    /**
     * Satu ODC berisi 1 sampai 4 ODP. Mengembalikan jumlah port yang dibuat, tidak lebih dari $maxPorts.
     *
     * @param  array{0: float, 1: float}  $center
     */
    private function seedOdc(Station $station, array $center, int $number, int $maxPorts): int
    {
        $prefix = sprintf('S%02d', $station->id);
        $odcCode = sprintf('%02d', $number);
        // Makin banyak ODC, makin lebar sebarannya dari pusat stasiun.
        $spread = 0.02 + min($number, 30) * 0.001;
        $odcLat = $center[0] + $this->jitter($spread);
        $odcLng = $center[1] + $this->jitter($spread);

        $made = 0;
        $odpCount = mt_rand(1, Odp::MAX_PER_ODC);
        for ($n = 1; $n <= $odpCount && $made < $maxPorts; $n++) {
            $located = mt_rand(1, 100) > self::UNLOCATED_PERCENT;
            $odp = Odp::query()->create([
                'station_id' => $station->id,
                'kode' => "ODP-{$prefix}-{$odcCode}-{$n}",
                'odc' => "ODC-{$prefix}-{$odcCode}",
                'status' => mt_rand(1, 10) > 1 ? 'Aktif' : 'Maintenance',
                'kota' => $station->kota,
                'latitude' => $located ? round($odcLat + $this->jitter(0.006), 7) : null,
                'longitude' => $located ? round($odcLng + $this->jitter(0.006), 7) : null,
                'keterangan' => self::MARKER,
            ]);

            $made += $this->seedPorts($odp, $maxPorts - $made);
        }

        return $made;
    }

    /** Mengembalikan jumlah port yang dibuat, paling banyak $maxPorts. */
    private function seedPorts(Odp $odp, int $maxPorts): int
    {
        $profile = $this->pick(['penuh' => 15, 'baru' => 15, 'bongkar' => 5, 'campur' => 65]);
        $portCount = min(mt_rand(1, 4) === 1 ? 4 : Odp::MAX_PORTS, $maxPorts);
        $now = now();
        $rows = [];

        for ($port = 1; $port <= $portCount; $port++) {
            $status = match ($profile) {
                'penuh' => 'Terisi',
                'baru' => 'Kosong',
                'bongkar' => 'Dismantle',
                default => $this->pick(['Terisi' => 50, 'Kosong' => 30, 'Isolir' => 12, 'Dismantle' => 8]),
            };
            $hasCustomer = in_array($status, ['Terisi', 'Isolir'], true);

            $rows[] = [
                'odp_id' => $odp->id,
                'port' => $port,
                'status' => $status,
                'id_pelanggan' => $hasCustomer ? '1525'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT) : null,
                'sn_ont' => $hasCustomer ? 'ZTEG'.strtoupper(str_pad(dechex(mt_rand(0, 0xFFFFFFF)), 8, '0', STR_PAD_LEFT)) : null,
                'remark' => match ($status) {
                    'Isolir' => 'Tunggakan tagihan',
                    'Dismantle' => 'Pelanggan berhenti berlangganan',
                    default => null,
                },
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        OdpPort::query()->insert($rows);

        return count($rows);
    }

    private function jitter(float $range): float
    {
        return (mt_rand() / mt_getrandmax() * 2 - 1) * $range;
    }

    /**
     * Pilih satu kunci secara acak sesuai bobotnya.
     *
     * @param  array<string, int>  $weights
     */
    private function pick(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }
}
