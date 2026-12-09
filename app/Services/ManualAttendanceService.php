<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Setting;
use App\Models\User;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Absen manual oleh Admin untuk sales yang terkendala HP, dari adminManualAttendance di Code.gs.
 * Penanda manual dan alasannya disimpan di kolom koordinat dengan awalan "MANUAL"; foto dan link peta dikosongkan.
 */
class ManualAttendanceService
{
    public const PREFIX = 'MANUAL';

    public function __construct(private OdpVisitService $visits) {}

    /**
     * @param  array{tanggal: string, jam: string, alasan: string, stasiun?: ?string, target_visit?: ?int, target_closing_hc?: ?int, visit_kemana?: ?string, odp?: ?string}  $data
     */
    public function clockIn(User $admin, User $sales, array $data): Attendance
    {
        $date = $data['tanggal'];
        $this->guardDate($sales, $date);

        if ($this->find($sales, $date)) {
            throw new AttendanceRejected("{$sales->name} sudah memiliki data clock-in pada {$date}.");
        }

        $odps = $this->visits->findCodes(self::codes($data['odp'] ?? null));
        $time = $this->time($data['jam']);
        [$maxH, $maxM] = array_map('intval', explode(':', Setting::value(Setting::MAX_CLOCK_IN)));
        [$h, $m] = array_map('intval', explode(':', $time));

        $record = Attendance::query()->create([
            'legacy_id' => 'ABS-'.str_replace('-', '', $date).str_replace(':', '', $time).'M',
            'user_id' => $sales->id,
            'tanggal' => $date,
            'username' => $sales->username,
            'nama_sales' => $sales->name,
            'status_sales' => $sales->status,
            'provinsi' => $sales->provinsi,
            'stasiun' => $sales->stasiun,
            'jam_in' => $time,
            'status_in' => ($h * 60 + $m) > ($maxH * 60 + $maxM) ? 'Late' : 'On Time',
            'koordinat_in' => $this->mark($admin, $data['alasan']),
            'stasiun_in' => trim((string) ($data['stasiun'] ?? '')) ?: $sales->stasiun,
            'target_visit' => $data['target_visit'] ?? null,
            'visit_kemana_in' => trim((string) ($data['visit_kemana'] ?? '')) ?: null,
            'target_closing_hc' => $data['target_closing_hc'] ?? null,
        ]);
        $this->visits->createPlan($record, $odps->values(), manual: true);

        return $record;
    }

    /**
     * WO dan HC yang diketik Admin hanya dipakai bila sales belum mencatat rumah di Kunjungan ODP.
     * Kalau sudah ada data rumah, angkanya mengikuti data rumah seperti clock-out biasa.
     *
     * @param  array{tanggal: string, jam: string, alasan: string, stasiun?: ?string, visit_kemana?: ?string, aktual_wo?: ?int, aktual_hc?: ?int, cid?: ?string, odp?: ?string, alasan_odp?: ?string}  $data
     */
    public function clockOut(User $admin, User $sales, array $data): Attendance
    {
        $date = $data['tanggal'];
        $this->guardDate($sales, $date);

        $record = $this->find($sales, $date);
        if (! $record) {
            throw new AttendanceRejected("{$sales->name} belum clock-in pada {$date}. Input clock-in manual terlebih dahulu.");
        }
        if ($record->jam_out) {
            throw new AttendanceRejected("{$sales->name} sudah clock-out pada {$date} pukul ".substr($record->jam_out, 0, 5).'.');
        }

        $time = $this->time($data['jam']);
        if ($record->jam_in && $time <= $record->jam_in) {
            throw new AttendanceRejected('Jam clock-out harus setelah jam clock-in ('.substr($record->jam_in, 0, 5).').');
        }

        $cids = collect(preg_split('/[,\n]/', (string) ($data['cid'] ?? '')))->map(fn ($c) => trim($c))->filter()->implode(', ');

        $odps = $this->visits->findCodes(self::codes($data['odp'] ?? null));
        $houses = $record->load('odpVisits.houses')->houseCounts();
        $fromHouses = $houses['rumah'] > 0;

        DB::transaction(function () use ($record, $admin, $data, $time, $cids, $odps, $houses, $fromHouses) {
            $record->update([
                'jam_out' => $time,
                'status_out' => 'Completed',
                'koordinat_out' => $this->mark($admin, $data['alasan']),
                'maps_out' => null,
                'foto_out' => null,
                'stasiun_out' => trim((string) ($data['stasiun'] ?? '')) ?: $record->stasiun_in,
                'visit_kemana_out' => trim((string) ($data['visit_kemana'] ?? '')) ?: null,
                'aktual_wo' => $fromHouses ? $houses['wo'] : ($data['aktual_wo'] ?? null),
                'aktual_hc' => $fromHouses ? $houses['hc'] : ($data['aktual_hc'] ?? null),
                'aktual_ditolak' => $fromHouses ? $houses['ditolak'] : null,
                // CID dari rumah WO dan HC digabung dengan CID yang diketik Admin.
                'cid_list' => collect(explode(', ', (string) OdpHouseService::cidList($record)))->merge(explode(', ', $cids))
                    ->filter()->unique(fn (string $cid) => strtoupper($cid))->implode(', ') ?: null,
            ]);
            if (filled($data['alasan_odp'] ?? null)) {
                $record->update(['odp_skip_reason' => trim($data['alasan_odp']), 'odp_skip_at' => now()]);
            }
            GpsTrack::query()->where('attendance_legacy_id', $record->legacy_id)->update(['status_koneksi' => 'COMPLETED']);
            $this->visits->recordManualActual($record, $odps);
        });

        return $record;
    }

    /** @return list<string> kode ODP dari isian yang dipisah koma, spasi, atau baris baru */
    private static function codes(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $text))));
    }

    private function find(User $sales, string $date): ?Attendance
    {
        return Attendance::query()->whereRaw('LOWER(username) = ?', [strtolower($sales->username)])
            ->whereDate('tanggal', $date)->latest('id')->first();
    }

    private function guardDate(User $sales, string $date): void
    {
        if ($date > Timezone::nowFor($sales->provinsi)->toDateString()) {
            throw new AttendanceRejected('Tidak bisa input absen untuk tanggal yang belum terjadi.');
        }
    }

    private function time(string $hm): string
    {
        return strlen($hm) === 5 ? $hm.':00' : $hm;
    }

    private function mark(User $admin, string $reason): string
    {
        return self::PREFIX.' oleh Admin '.$admin->name.' ('.CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s').'): '.mb_substr(trim($reason), 0, 200);
    }
}
