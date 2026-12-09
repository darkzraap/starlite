<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\OdpHouse;
use App\Models\User;

/**
 * Rumah yang dikunjungi sales di sekitar ODP (Rumah 1, 2, 3, ...), masing-masing dengan hasilnya.
 * Setiap perubahan menghitung ulang aktual WO, HC, dan ditolak di absensi, jadi rekap, gaji, dan statistik PIC
 * langsung ikut berubah tanpa menunggu clock-out. CID rumah WO dan HC ikut disalin ke daftar CID absensi.
 */
class OdpHouseService
{
    /** Batas wajar rumah per ODP, supaya salah tekan berulang tidak membanjiri data. */
    public const MAX_PER_ODP = 100;

    public function __construct(private OdpVisitService $visits) {}

    /**
     * @param  array{hasil: string, tolak?: ?string, cid?: ?string, alasan?: ?string, nama?: ?string, no_hp?: ?string, alamat?: ?string, catatan?: ?string, lat: float|string, lng: float|string, akurasi?: int|string|null}  $data
     */
    public function add(User $user, AttendanceOdp $visit, array $data): OdpHouse
    {
        $record = $visit->attendance;
        $this->visits->assertEditable($user, $record);
        if (! $visit->isActive()) {
            throw new AttendanceRejected("ODP {$visit->kode} sudah dihapus dari daftar kunjungan.");
        }
        if (! $visit->hasEvidence()) {
            throw new AttendanceRejected("Kirim evidence {$visit->kode} dulu, baru catat rumah yang dikunjungi di sekitarnya.");
        }
        if ($visit->houses()->count() >= self::MAX_PER_ODP) {
            throw new AttendanceRejected('Satu ODP maksimal '.self::MAX_PER_ODP.' rumah. Catat rumah berikutnya di ODP lain.');
        }

        $house = $visit->houses()->create([...$this->values($data), ...$this->location($visit, $data)]);
        $this->syncTotals($record);

        return $house;
    }

    /**
     * @param  array{hasil: string, tolak?: ?string, cid?: ?string, alasan?: ?string, nama?: ?string, no_hp?: ?string, alamat?: ?string, catatan?: ?string}  $data
     */
    public function update(User $user, OdpHouse $house, array $data): OdpHouse
    {
        $record = $house->visit->attendance;
        $this->visits->assertEditable($user, $record);

        $house->update($this->values($data));
        $this->syncTotals($record);

        return $house;
    }

    public function remove(User $user, OdpHouse $house): void
    {
        $record = $house->visit->attendance;
        $this->visits->assertEditable($user, $record);

        $house->delete();
        $this->syncTotals($record);
    }

    /** Nomor rumah di ODP-nya (Rumah 1, 2, ...), mengikuti urutan pencatatan. */
    public static function number(OdpHouse $house): int
    {
        return OdpHouse::query()->where('attendance_odp_id', $house->attendance_odp_id)->where('id', '<=', $house->id)->count();
    }

    /**
     * Posisi sales saat mencatat rumah, dan jaraknya ke titik ODP (salinan saat dipilih, atau ODP Track bila masih ada).
     *
     * @return array{lat: float, lng: float, akurasi_m: ?int, jarak_m: ?int}
     */
    private function location(AttendanceOdp $visit, array $data): array
    {
        $lat = round((float) $data['lat'], 7);
        $lng = round((float) $data['lng'], 7);
        $odpLat = $visit->odp_lat ?? $visit->odp?->latitude;
        $odpLng = $visit->odp_lng ?? $visit->odp?->longitude;

        return [
            'lat' => $lat,
            'lng' => $lng,
            'akurasi_m' => filled($data['akurasi'] ?? null) ? min(100000, (int) round((float) $data['akurasi'])) : null,
            'jarak_m' => $odpLat !== null && $odpLng !== null
                ? (int) round(OdpVisitService::distanceMeters((float) $odpLat, (float) $odpLng, $lat, $lng))
                : null,
        ];
    }

    private function syncTotals(Attendance $record): void
    {
        $counts = $record->load('odpVisits.houses')->houseCounts();
        $record->update([
            'aktual_wo' => $counts['wo'],
            'aktual_hc' => $counts['hc'],
            'aktual_ditolak' => $counts['ditolak'],
            'cid_list' => self::cidList($record),
        ]);
    }

    /** CID semua rumah WO dan HC di absensi ini, dipisah koma seperti kolom CID_List lama. */
    public static function cidList(Attendance $record): ?string
    {
        return $record->odpHouses()->pluck('cid')->filter()->unique()->implode(', ') ?: null;
    }

    /**
     * Hanya isian yang sesuai hasilnya yang disimpan; isian kategori lain dikosongkan.
     *
     * @return array<string, ?string>
     */
    private function values(array $data): array
    {
        $tolak = $data['hasil'] === OdpHouse::DITOLAK ? $data['tolak'] : null;
        $text = fn (string $key) => ($value = trim((string) ($data[$key] ?? ''))) !== '' ? $value : null;
        $prospek = $tolak === OdpHouse::PROSPEK;

        return [
            'hasil' => $data['hasil'],
            'tolak' => $tolak,
            'cid' => in_array($data['hasil'], OdpHouse::WITH_CID, true) && $text('cid') ? strtoupper($text('cid')) : null,
            'alasan' => $tolak === OdpHouse::TIDAK_BERMINAT ? $text('alasan') : null,
            'nama' => $prospek ? $text('nama') : null,
            'no_hp' => $prospek ? $text('no_hp') : null,
            'alamat' => $prospek ? $text('alamat') : null,
            'catatan' => $prospek ? $text('catatan') : null,
            'tanggal_kembali' => $prospek ? $text('tanggal_kembali') : null,
        ];
    }
}
