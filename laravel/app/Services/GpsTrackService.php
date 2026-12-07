<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\User;
use App\Support\Geo;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rekaman rute GPS sales selama jam kerja (syncGpsTracking di Code.gs).
 * Titik awal dan akhir dicatat server saat clock-in dan clock-out; titik di antaranya dikirim HP secara berkala.
 */
class GpsTrackService
{
    public const TYPES = ['TRACK', 'CLOCK_IN', 'CLOCK_OUT', 'DISCONNECTED', 'RECONNECTED'];

    public const MAX_POINTS = 5000;

    /** Tipe yang selalu disimpan walau jamnya sama dengan titik sebelumnya. */
    private const ALWAYS = ['DISCONNECTED', 'RECONNECTED', 'CLOCK_OUT'];

    public function start(Attendance $attendance, User $user, float $lat, float $lng): GpsTrack
    {
        return $this->merge($attendance, $user, [[
            'type' => 'CLOCK_IN', 'lat' => $lat, 'lng' => $lng,
            'time' => Timezone::nowFor($user->provinsi)->format('H:i:s'), 'acc' => 0, 'note' => 'Titik awal clock-in',
        ]], 'CONNECTED');
    }

    public function finish(Attendance $attendance, User $user, float $lat, float $lng): GpsTrack
    {
        return $this->merge($attendance, $user, [[
            'type' => 'CLOCK_OUT', 'lat' => $lat, 'lng' => $lng,
            'time' => Timezone::nowFor($user->provinsi)->format('H:i:s'), 'acc' => 0, 'note' => 'Titik akhir clock-out',
        ]], 'COMPLETED');
    }

    /**
     * Gabungkan titik kiriman HP. Absensi harus milik user itu sendiri; setelah clock-out rute dikunci.
     *
     * @param  list<array<string, mixed>>  $points
     */
    public function sync(User $user, string $attendanceLegacyId, array $points, string $status): GpsTrack
    {
        $attendance = Attendance::query()->where('legacy_id', $attendanceLegacyId)
            ->whereRaw('LOWER(username) = ?', [strtolower($user->username)])->first();
        if (! $attendance) {
            throw new AttendanceRejected('Absensi untuk rute ini tidak ditemukan.');
        }
        if ($attendance->jam_out) {
            throw new AttendanceRejected('Rute hari ini sudah ditutup karena kamu sudah clock-out.');
        }

        return $this->merge($attendance, $user, $points, $status);
    }

    /**
     * @param  list<array<string, mixed>>  $new
     */
    private function merge(Attendance $attendance, User $user, array $new, string $status): GpsTrack
    {
        return DB::transaction(function () use ($attendance, $user, $new, $status) {
            $track = GpsTrack::query()
                ->where('attendance_legacy_id', $attendance->legacy_id)->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
                ->lockForUpdate()->first()
                ?? new GpsTrack([
                    'attendance_legacy_id' => $attendance->legacy_id, 'username' => $attendance->username,
                    'tanggal' => $attendance->tanggal, 'nama_sales' => $attendance->nama_sales, 'waypoints' => [],
                ]);

            $points = $track->waypoints ?? [];
            foreach ($new as $p) {
                $p = $this->clean($p);
                $last = $points[array_key_last($points)] ?? null;
                if ((! $last || $last['time'] !== $p['time'] || in_array($p['type'], self::ALWAYS, true)) && count($points) < self::MAX_POINTS) {
                    $points[] = $p;
                }
            }

            $track->fill([
                'status_koneksi' => $status,
                'last_sync' => CarbonImmutable::now('Asia/Jakarta'),
                'total_titik' => count($points),
                'total_jarak_km' => Geo::routeKm($points),
                'waypoints' => $points,
            ])->save();

            return $track;
        });
    }

    /** @return array{type: string, lat: float, lng: float, time: string, acc: int, note: string} */
    private function clean(array $p): array
    {
        return [
            'type' => in_array($p['type'] ?? '', self::TYPES, true) ? $p['type'] : 'TRACK',
            'lat' => round((float) ($p['lat'] ?? 0), 6),
            'lng' => round((float) ($p['lng'] ?? 0), 6),
            'time' => mb_substr((string) ($p['time'] ?? ''), 0, 8),
            'acc' => (int) round((float) ($p['acc'] ?? 0)),
            'note' => mb_substr((string) ($p['note'] ?? ''), 0, 255),
        ];
    }
}
