<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\OdpHouse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Rumah yang dikunjungi sales di sekitar ODP (Rumah 1, 2, 3, ...), masing-masing dengan hasilnya.
 * Setiap perubahan menghitung ulang aktual WO, HC, dan ditolak di absensi, jadi rekap, gaji, dan statistik PIC
 * langsung ikut berubah tanpa menunggu clock-out. CID rumah WO dan HC ikut disalin ke daftar CID absensi.
 */
class OdpHouseService
{
    /** Batas wajar rumah per ODP, supaya salah tekan berulang tidak membanjiri data. */
    public const MAX_PER_ODP = 100;

    /** Pengingat prospek muncul mulai sekian hari sebelum tanggal visit kembali. */
    public const REMINDER_DAYS_AHEAD = 3;

    /** Prospek yang terlewat tetap diingatkan sekian hari, lalu hilang sendiri. */
    public const REMINDER_DAYS_BEHIND = 7;

    public function __construct(private OdpVisitService $visits) {}

    /**
     * Semua prospek (Ditolak · Prospek) yang dicatat sales ini, dari absensi mana pun.
     *
     * @return Builder<OdpHouse>
     */
    public function prospectsOf(User $user): Builder
    {
        return OdpHouse::query()
            ->where('hasil', OdpHouse::DITOLAK)
            ->where('tolak', OdpHouse::PROSPEK)
            ->whereHas('visit.attendance', fn ($q) => $q->whereRaw('LOWER(username) = ?', [strtolower($user->username)]));
    }

    /**
     * Prospek milik sales ini yang tanggal visit kembalinya sudah dekat (atau baru terlewat) dan belum di-follow up, yang paling dekat di atas.
     *
     * @return Collection<int, OdpHouse>
     */
    public function reminders(User $user, CarbonImmutable $today): Collection
    {
        return $this->prospectsOf($user)
            ->whereNull('followed_up_at')
            ->whereDate('tanggal_kembali', '>=', $today->subDays(self::REMINDER_DAYS_BEHIND)->toDateString())
            ->whereDate('tanggal_kembali', '<=', $today->addDays(self::REMINDER_DAYS_AHEAD)->toDateString())
            ->with('visit:id,kode')
            ->orderBy('tanggal_kembali')
            ->orderBy('id')
            ->get();
    }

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

        $values = $this->values($data);
        // Tanggal visit kembali yang baru berarti follow up yang baru, jadi tanda sudah di-follow up dilepas.
        if (($values['tanggal_kembali'] ?? null) !== $house->tanggal_kembali?->toDateString()) {
            $values += ['followed_up_at' => null, 'followup_note' => null];
        }
        $house->update($values);
        $this->syncTotals($record);

        return $house;
    }

    /** Sales menandai prospeknya sudah di-follow up, dengan catatan yang boleh dikosongkan. Dikirim lagi berarti follow up terbaru: waktu dan catatannya menggantikan yang lama. */
    public function followUp(User $user, OdpHouse $house, ?string $note): OdpHouse
    {
        if ($house->hasil !== OdpHouse::DITOLAK || $house->tolak !== OdpHouse::PROSPEK) {
            throw new AttendanceRejected('Hanya rumah Ditolak · Prospek yang bisa ditandai sudah di-follow up.');
        }
        if (strcasecmp((string) $house->visit->attendance->username, $user->username) !== 0) {
            throw new AttendanceRejected('Prospek ini dicatat oleh sales lain.');
        }
        $house->forceFill(['followed_up_at' => now(), 'followup_note' => filled($note) ? trim($note) : null])->save();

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
