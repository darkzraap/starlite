<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Setting;
use App\Models\User;
use App\Support\Timezone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;

/**
 * Clock-in dan clock-out sales, dipindahkan dari submitAttendance di Code.gs.
 * Jam dan tanggal selalu dihitung di server memakai zona waktu provinsi sales,
 * jadi jam di HP sales tidak berpengaruh.
 */
class AttendanceService
{
    public const PHOTO_DISK = 'local';

    public function __construct(private GpsTrackService $gps, private OdpVisitService $visits) {}

    public function today(User $user): ?Attendance
    {
        return Attendance::query()
            ->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
            ->whereDate('tanggal', Timezone::nowFor($user->provinsi)->toDateString())
            ->latest('id')
            ->first();
    }

    /**
     * @param  array{stasiun_in: list<string>, target_visit: int, target_closing_hc: ?int, visit_kemana_in: string, odp_ids?: list<int>, lat: float, lng: float}  $data
     */
    public function clockIn(User $user, array $data, UploadedFile $photo): Attendance
    {
        return $this->locked($user, function () use ($user, $data, $photo) {
            $now = Timezone::nowFor($user->provinsi);

            if ($this->today($user)) {
                throw new AttendanceRejected("Kamu sudah clock-in hari ini ({$now->format('d/m/Y')}).");
            }

            // Dicek sebelum apa pun disimpan, supaya clock-in yang ditolak tidak meninggalkan data.
            $plan = $this->visits->resolvePlan($data['stasiun_in'], $data['odp_ids'] ?? [], $now->toDateString());

            $maxIn = Setting::value(Setting::MAX_CLOCK_IN);
            $time = $now->format('H:i:s');
            $coords = $this->coords($data);

            $record = Attendance::query()->create([
                'legacy_id' => $this->newId($now->format('YmdHis')),
                'user_id' => $user->id,
                'tanggal' => $now->toDateString(),
                'username' => $user->username,
                'nama_sales' => $user->name,
                'status_sales' => $user->status,
                'provinsi' => $user->provinsi,
                'stasiun' => $user->stasiun,
                'jam_in' => $time,
                'status_in' => $time > $maxIn.':00' ? 'Late' : 'On Time',
                'koordinat_in' => $coords,
                'maps_in' => $this->mapsUrl($data),
                'foto_in' => $this->storePhoto($photo, $user, $now->toDateString(), 'IN', $time),
                'stasiun_in' => implode(', ', $data['stasiun_in']),
                'target_visit' => $data['target_visit'],
                'visit_kemana_in' => $data['visit_kemana_in'],
                'target_closing_hc' => $data['target_closing_hc'] ?? null,
            ]);
            $this->visits->createPlan($record, $plan);

            // Titik awal rute GPS; titik berikutnya dikirim HP selama jam kerja.
            $this->gps->start($record, $user, (float) $data['lat'], (float) $data['lng']);

            return $record;
        });
    }

    /**
     * @param  array{stasiun_out: list<string>, visit_kemana_out: string, aktual_wo: int, aktual_hc: int, pending_wo: int, cid: list<string>, lat: float, lng: float}  $data
     */
    public function clockOut(User $user, array $data, UploadedFile $photo): Attendance
    {
        return $this->locked($user, function () use ($user, $data, $photo) {
            $now = Timezone::nowFor($user->provinsi);
            $zone = Timezone::forProvinsi($user->provinsi);
            $record = $this->today($user);

            if (! $record) {
                throw new AttendanceRejected('Kamu belum clock-in hari ini.');
            }
            if ($record->jam_out) {
                throw new AttendanceRejected('Kamu sudah clock-out hari ini.');
            }

            $minOut = Setting::value(Setting::MIN_CLOCK_OUT);
            if ($now->format('H:i') < $minOut) {
                throw new AttendanceRejected("Clock-out baru bisa mulai pukul {$minOut} {$zone['label']}. Sekarang pukul {$now->format('H:i')} {$zone['label']}.");
            }

            if (GpsTrack::query()->where('attendance_legacy_id', $record->legacy_id)->where('status_koneksi', 'DISCONNECTED')->exists()) {
                throw new AttendanceRejected('Koneksi GPS terputus. Sambungkan kembali GPS di halaman absen sebelum clock-out.');
            }

            $this->visits->assertComplete($record);

            $time = $now->format('H:i:s');

            DB::transaction(function () use ($record, $data, $photo, $user, $now, $time) {
                $record->update([
                    'jam_out' => $time,
                    'status_out' => 'Completed',
                    'koordinat_out' => $this->coords($data),
                    'maps_out' => $this->mapsUrl($data),
                    'foto_out' => $this->storePhoto($photo, $user, $now->toDateString(), 'OUT', $time),
                    'stasiun_out' => implode(', ', $data['stasiun_out']),
                    'visit_kemana_out' => $data['visit_kemana_out'],
                    'aktual_wo' => $data['aktual_wo'],
                    'aktual_hc' => $data['aktual_hc'],
                    'pending_wo' => $data['pending_wo'],
                    'cid_list' => implode(', ', $data['cid']),
                ]);

                // Sama dengan aplikasi lama: rute GPS hari itu ditutup dengan titik akhir dan ditandai selesai.
                $this->gps->finish($record, $user, (float) $data['lat'], (float) $data['lng']);
            });

            return $record;
        });
    }

    /** Satu sales tidak bisa mengirim dua absen bersamaan (mis. tombol ditekan dua kali). */
    private function locked(User $user, callable $callback): Attendance
    {
        return Cache::lock('absen:'.$user->id, 15)->block(10, $callback);
    }

    /** Format ID sama dengan Code.gs (ABS-yyyyMMddHHmmss), diberi akhiran bila bentrok dengan sales lain. */
    private function newId(string $stamp): string
    {
        $id = 'ABS-'.$stamp;
        while (Attendance::query()->where('legacy_id', $id)->exists()) {
            $id = 'ABS-'.$stamp.'-'.random_int(100, 999);
        }

        return $id;
    }

    private function coords(array $data): string
    {
        return round((float) $data['lat'], 6).', '.round((float) $data['lng'], 6);
    }

    private function mapsUrl(array $data): string
    {
        return 'https://www.google.com/maps?q='.round((float) $data['lat'], 6).','.round((float) $data['lng'], 6);
    }

    /** Folder foto milik satu username di disk privat. */
    public static function photoFolder(string $username): string
    {
        return 'absensi/'.preg_replace('/[^a-z0-9_.-]/i', '_', $username);
    }

    /**
     * Foto selfie diperkecil (sisi terpanjang 1280px, JPEG 80%) dan disimpan di disk privat.
     * Kolom foto_in/foto_out menyimpan path relatif; data lama tetap berisi link Google Drive.
     */
    private function storePhoto(UploadedFile $photo, User $user, string $date, string $type, string $time): string
    {
        return self::savePhoto($photo, self::photoFolder($user->username).'/'.$date.'/CLOCK_'.$type.'_'.str_replace(':', '-', $time).'.jpg');
    }

    /** Perkecil foto lalu simpan di disk privat pada path yang diberikan. */
    public static function savePhoto(UploadedFile $photo, string $path): string
    {
        $image = ImageManager::usingDriver(Driver::class)->decodePath($photo->getRealPath());
        $jpeg = $image->orient()->scaleDown(1280, 1280)->encode(new JpegEncoder(quality: 80));
        Storage::disk(self::PHOTO_DISK)->put($path, $jpeg->toString());

        return $path;
    }
}
