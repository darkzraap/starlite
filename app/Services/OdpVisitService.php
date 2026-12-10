<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Setting;
use App\Models\Station;
use App\Models\User;
use App\Support\Timezone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Rencana dan realisasi kunjungan ODP sales.
 * Saat clock-in sales memilih ODP di stasiun bertugasnya (plan). Selama bekerja tiap ODP di daftar kunjungan
 * butuh evidence: foto dan lokasi yang dekat dengan titik ODP. Sales boleh menghapus atau menambah ODP;
 * clock-out baru bisa setelah minimal 1 rumah tercatat, atau setelah alasan tidak ada rumah diisi.
 * Satu ODP hanya boleh ada di daftar kunjungan satu sales per tanggal, supaya sales tersebar.
 */
class OdpVisitService
{
    /**
     * ODP berkoordinat di stasiun-stasiun itu, yang bisa dipilih sales.
     *
     * @param  list<string>  $stationNames
     * @return Collection<int, Odp>
     */
    public function selectable(array $stationNames): Collection
    {
        $stationIds = Station::query()->whereIn('nama', $this->clean($stationNames))->pluck('id');
        if ($stationIds->isEmpty()) {
            return collect();
        }

        return Odp::query()->with('station:id,nama')
            ->whereIn('station_id', $stationIds)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->orderBy('kode')
            ->get(['id', 'station_id', 'kode', 'odc', 'kelurahan', 'kecamatan', 'latitude', 'longitude']);
    }

    /**
     * ODP yang sedang ada di daftar kunjungan sales lain pada tanggal itu (belum dihapus dari daftarnya).
     *
     * @return Collection<string, string> kode ODP huruf besar => nama sales
     */
    public function takenBy(string $date, ?int $exceptAttendanceId = null): Collection
    {
        return AttendanceOdp::query()
            ->join('attendances', 'attendances.id', '=', 'attendance_odps.attendance_id')
            ->whereDate('attendances.tanggal', $date)
            ->whereNull('attendance_odps.removed_at')
            ->when($exceptAttendanceId, fn ($q) => $q->where('attendances.id', '!=', $exceptAttendanceId))
            ->orderBy('attendance_odps.id')
            ->get(['attendance_odps.kode', 'attendances.nama_sales'])
            ->mapWithKeys(fn ($row) => [mb_strtoupper($row->kode) => $row->nama_sales]);
    }

    /**
     * Pilihan ODP saat clock-in. Wajib minimal satu bila stasiun bertugas punya ODP berkoordinat
     * yang belum dipilih sales lain pada tanggal itu.
     *
     * @param  list<string>  $stationNames
     * @param  list<int|string>  $odpIds
     * @return Collection<int, Odp>
     */
    public function resolvePlan(array $stationNames, array $odpIds, string $date): Collection
    {
        $options = $this->selectable($stationNames)->keyBy('id');
        $taken = $this->takenBy($date);
        $ids = collect($odpIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            if ($this->hasFree($options, $taken)) {
                throw new AttendanceRejected('Pilih minimal 1 ODP yang akan dikunjungi di peta Rencana Kunjungan ODP.');
            }

            return collect();
        }

        if ($ids->contains(fn (int $id) => ! $options->has($id))) {
            throw new AttendanceRejected('Ada ODP yang bukan dari stasiun bertugas yang dipilih. Pilih ulang ODP di peta.');
        }

        $plan = $ids->map(fn (int $id) => $options[$id]);
        $this->assertFree($plan, $taken);

        return $plan;
    }

    /**
     * @param  Collection<int, Odp>  $options
     * @param  Collection<string, string>  $taken
     */
    private function hasFree(Collection $options, Collection $taken): bool
    {
        return $options->contains(fn (Odp $odp) => ! $taken->has(mb_strtoupper($odp->kode)));
    }

    /**
     * @param  Collection<int, Odp>  $odps
     * @param  Collection<string, string>  $taken
     */
    private function assertFree(Collection $odps, Collection $taken): void
    {
        $clash = $odps->filter(fn (Odp $odp) => $taken->has(mb_strtoupper($odp->kode)));
        if ($clash->isNotEmpty()) {
            $list = $clash->map(fn (Odp $odp) => "{$odp->kode} oleh {$taken[mb_strtoupper($odp->kode)]}")->implode(', ');

            throw new AttendanceRejected("ODP sudah dipilih sales lain hari ini: {$list}. Pilih ODP lain di peta.");
        }
    }

    /** @param  Collection<int, Odp>  $odps */
    public function createPlan(Attendance $record, Collection $odps, bool $manual = false): void
    {
        $odps->each(fn (Odp $odp) => $record->odpVisits()->create($this->snapshot($odp) + ['planned' => true, 'manual' => $manual]));
    }

    /**
     * Tambah ODP ke daftar kunjungan hari ini. ODP plan yang pernah dihapus dikembalikan sebagai plan.
     *
     * @param  list<int|string>  $odpIds
     */
    public function add(User $user, Attendance $record, array $odpIds): int
    {
        $this->guardOpen($user, $record);
        $this->guardNotSkipped($record);
        $options = $this->selectable($this->stationsOf($record))->keyBy('id');
        $ids = collect($odpIds)->map(fn ($id) => (int) $id)->unique()->filter(fn (int $id) => $options->has($id));
        if ($ids->isEmpty()) {
            throw new AttendanceRejected('Pilih ODP dari stasiun bertugas hari ini.');
        }

        $this->assertFree($ids->map(fn (int $id) => $options[$id]), $this->takenBy($record->tanggal->toDateString(), $record->id));

        $existing = $record->odpVisits()->get()->keyBy('kode');
        $added = 0;
        foreach ($ids as $id) {
            $odp = $options[$id];
            $visit = $existing[$odp->kode] ?? null;
            if ($visit?->isActive()) {
                continue;
            }
            $visit ? $visit->update(['removed_at' => null]) : $record->odpVisits()->create($this->snapshot($odp));
            $added++;
        }

        if ($added === 0) {
            throw new AttendanceRejected('ODP yang dipilih sudah ada di daftar kunjungan.');
        }

        return $added;
    }

    /** Hapus dari daftar kunjungan. ODP plan tetap tercatat sebagai plan; ODP tambahan dihapus sepenuhnya. */
    public function remove(User $user, AttendanceOdp $visit): void
    {
        $this->guardOpen($user, $visit->attendance);
        // Data rumah menempel pada ODP ini; jangan sampai ikut hilang karena salah tekan.
        $houses = $visit->houses()->count();
        if ($houses > 0) {
            throw new AttendanceRejected("{$visit->kode} sudah punya {$houses} data rumah. Hapus data rumahnya dulu kalau ODP ini memang mau dihapus.");
        }
        $this->deletePhoto($visit);

        if ($visit->planned) {
            $visit->update(['removed_at' => now(), 'foto' => null, 'lat' => null, 'lng' => null, 'jarak_m' => null, 'evidence_at' => null]);
        } else {
            $visit->delete();
        }
        $this->syncActualStation($visit->attendance);
    }

    /** Simpan foto dan lokasi sebagai bukti kunjungan. Ditolak bila sales terlalu jauh dari titik ODP. */
    public function sendEvidence(User $user, AttendanceOdp $visit, UploadedFile $photo, float $lat, float $lng): AttendanceOdp
    {
        $record = $visit->attendance;
        $this->guardOpen($user, $record);
        $this->guardNotSkipped($record);
        if (! $visit->isActive()) {
            throw new AttendanceRejected("ODP {$visit->kode} sudah dihapus dari daftar kunjungan.");
        }

        [$odpLat, $odpLng] = $this->odpPoint($visit);
        if ($odpLat === null) {
            throw new AttendanceRejected("ODP {$visit->kode} belum punya koordinat, jadi jaraknya tidak bisa dicek.");
        }

        $distance = (int) round(self::distanceMeters($lat, $lng, $odpLat, $odpLng));
        $radius = self::radius();
        if ($distance > $radius) {
            throw new AttendanceRejected("Evidence {$visit->kode} gagal: posisimu sekitar ".number_format($distance, 0, ',', '.')." m dari ODP, maksimal {$radius} m. Dekati titik ODP lalu kirim lagi.");
        }

        $now = Timezone::nowFor($user->provinsi);
        $path = AttendanceService::photoFolder($user->username).'/'.$record->tanggal->toDateString()
            .'/ODP_'.preg_replace('/[^A-Za-z0-9_.-]/', '_', $visit->kode).'_'.$now->format('H-i-s').'.jpg';

        $old = $visit->foto;
        AttendanceService::savePhoto($photo, $path);
        $visit->update([
            'foto' => $path,
            'lat' => round($lat, 7),
            'lng' => round($lng, 7),
            'jarak_m' => $distance,
            'evidence_at' => now(),
            'manual' => false,
            // ODP yang sudah dihapus dari ODP Track: salinan port sebelumnya dipertahankan.
            'ports' => $this->portSnapshot($visit->odp_id) ?? $visit->ports,
        ]);
        if ($old && $old !== $path) {
            Storage::disk(AttendanceService::PHOTO_DISK)->delete($old);
        }
        $this->syncActualStation($record);

        return $visit;
    }

    /**
     * Stasiun aktual di Attendance Harian langsung terisi dari ODP yang sudah punya evidence, tanpa menunggu clock-out.
     * Clock-out menghitungnya lagi, dan memakai stasiun bertugas bila tidak ada evidence sama sekali.
     */
    private function syncActualStation(Attendance $record): void
    {
        $stations = $record->load('odpVisits')->odpDone()->pluck('stasiun')->filter()->unique()->implode(', ');
        $record->update(['stasiun_out' => $stations ?: null]);
    }

    /**
     * Syarat clock-out sudah terpenuhi: minimal 1 rumah tercatat, atau alasan tidak ada rumah sudah diisi.
     * Tanpa ODP di daftar, syarat ini hanya dilewati selama stasiun bertugas belum punya ODP berkoordinat
     * yang masih bebas. Begitu Admin melengkapi titik koordinatnya, syarat berlaku lagi.
     */
    public function settled(Attendance $record): bool
    {
        if (filled($record->odp_skip_reason) || $record->odpHouses()->isNotEmpty()) {
            return true;
        }
        if ($record->odpVisits->isNotEmpty()) {
            return false;
        }

        return ! $this->hasFree($this->selectable($this->stationsOf($record)), $this->takenBy($record->tanggal->toDateString(), $record->id));
    }

    public function assertComplete(Attendance $record): void
    {
        if (! $this->settled($record->load('odpVisits.houses'))) {
            throw new AttendanceRejected($record->odpVisits->isEmpty()
                ? 'Titik ODP di stasiun bertugasmu sudah tersedia. Tambah ODP, kirim evidence, lalu catat minimal 1 rumah, atau isi alasan tidak ada rumah, sebelum clock-out.'
                : 'Catat minimal 1 rumah, atau isi alasan tidak ada rumah, sebelum clock-out.');
        }
    }

    /** Sales menyatakan tidak ada rumah yang dikunjungi hari ini, dengan alasannya. */
    public function skip(User $user, Attendance $record, string $reason): void
    {
        $this->guardOpen($user, $record);
        if ($record->load('odpVisits.houses')->odpHouses()->isNotEmpty()) {
            throw new AttendanceRejected('Sudah ada rumah tercatat hari ini, jadi alasan tidak ada rumah tidak diperlukan.');
        }
        $record->update(['odp_skip_reason' => trim($reason), 'odp_skip_at' => now()]);
    }

    /** Kunjungan hari ini masih boleh diubah: milik sales ini, belum clock-out, dan belum dinyatakan tanpa kunjungan. */
    public function assertEditable(User $user, Attendance $record): void
    {
        $this->guardOpen($user, $record);
        $this->guardNotSkipped($record);
    }

    public function unskip(User $user, Attendance $record): void
    {
        $this->guardOpen($user, $record);
        $record->update(['odp_skip_reason' => null, 'odp_skip_at' => null]);
    }

    /**
     * Absen manual oleh Admin: kode ODP dicatat tanpa foto dan tanpa cek jarak.
     *
     * @param  list<string>  $codes
     * @return Collection<string, Odp>
     */
    public function findCodes(array $codes): Collection
    {
        $codes = $this->clean($codes);
        if ($codes === []) {
            return collect();
        }

        $found = Odp::query()->with('station:id,nama')->whereIn('kode', $codes)->get()->keyBy(fn (Odp $o) => mb_strtoupper($o->kode));
        $unknown = collect($codes)->reject(fn (string $c) => $found->has(mb_strtoupper($c)));
        if ($unknown->isNotEmpty()) {
            throw new AttendanceRejected('Kode ODP tidak ditemukan: '.$unknown->implode(', ').'.');
        }

        return $found;
    }

    /**
     * Clock-out manual: daftar kode menjadi nilai aktual. Plan yang tidak ada di daftar ditandai dihapus.
     *
     * @param  Collection<string, Odp>  $odps
     */
    public function recordManualActual(Attendance $record, Collection $odps): void
    {
        if ($odps->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($record, $odps) {
            $existing = $record->odpVisits()->get()->keyBy(fn (AttendanceOdp $v) => mb_strtoupper($v->kode));
            $evidence = ['removed_at' => null, 'evidence_at' => now(), 'manual' => true];

            foreach ($odps as $key => $odp) {
                $visit = $existing[$key] ?? null;
                $values = $evidence + ['ports' => $this->portSnapshot($odp->id)];
                $visit ? $visit->update($values) : $record->odpVisits()->create($this->snapshot($odp) + $values);
            }

            $existing->except($odps->keys()->all())
                ->filter(fn (AttendanceOdp $v) => $v->isActive() && ! $v->hasEvidence())
                ->each(fn (AttendanceOdp $v) => $v->planned ? $v->update(['removed_at' => now()]) : $v->delete());
        });
    }

    public static function radius(): int
    {
        return max(10, (int) Setting::value(Setting::ODP_RADIUS));
    }

    /** Jarak dua titik di permukaan bumi (rumus haversine), dalam meter. */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $rad = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $rad / 2) ** 2
            + cos($lat1 * $rad) * cos($lat2 * $rad) * sin(($lng2 - $lng1) * $rad / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** @return list<string> */
    public function stationsOf(Attendance $record): array
    {
        return $this->clean(explode(',', (string) ($record->stasiun_in ?: $record->stasiun)));
    }

    /** Hanya pemilik absensi hari ini yang belum clock-out boleh mengubah kunjungan ODP. */
    private function guardOpen(User $user, Attendance $record): void
    {
        if (strcasecmp($record->username, $user->username) !== 0) {
            abort(404);
        }
        if ($record->jam_out) {
            throw new AttendanceRejected('Kamu sudah clock-out, kunjungan ODP hari ini tidak bisa diubah lagi.');
        }
        if ($record->tanggal->toDateString() !== Timezone::nowFor($user->provinsi)->toDateString()) {
            throw new AttendanceRejected('Kunjungan ODP hanya bisa diubah pada hari absen yang sama.');
        }
    }

    /**
     * Titik ODP saat ini; salinan saat dipilih dipakai bila data ODP sudah dihapus.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function odpPoint(AttendanceOdp $visit): array
    {
        $odp = $visit->odp;
        if ($odp && $odp->latitude !== null && $odp->longitude !== null) {
            return [$odp->latitude, $odp->longitude];
        }

        return [$visit->odp_lat, $visit->odp_lng];
    }

    /** @return array<string, mixed> */
    private function snapshot(Odp $odp): array
    {
        return [
            'odp_id' => $odp->id,
            'kode' => $odp->kode,
            'stasiun' => $odp->station?->nama,
            'odp_lat' => $odp->latitude,
            'odp_lng' => $odp->longitude,
        ];
    }

    /**
     * Status tiap port ODP saat ini, disalin ke riwayat kunjungan. Null bila ODP sudah tidak ada di ODP Track.
     *
     * @return list<array{port: int, status: string, id_pelanggan: ?string, sn_ont: ?string, remark: ?string}>|null
     */
    private function portSnapshot(?int $odpId): ?array
    {
        if ($odpId === null || ! Odp::query()->whereKey($odpId)->exists()) {
            return null;
        }

        return OdpPort::query()->where('odp_id', $odpId)->orderBy('port')
            ->get(['port', 'status', 'id_pelanggan', 'sn_ont', 'remark'])
            ->map(fn (OdpPort $p) => [
                'port' => $p->port,
                'status' => $p->status,
                'id_pelanggan' => $p->id_pelanggan,
                'sn_ont' => $p->sn_ont,
                'remark' => $p->remark,
            ])->all();
    }

    /** Alasan tidak ada rumah menutup kunjungan hari itu: tidak ada ODP, evidence, atau rumah baru. */
    private function guardNotSkipped(Attendance $record): void
    {
        if (filled($record->odp_skip_reason)) {
            throw new AttendanceRejected('Kamu sudah mengisi alasan tidak ada rumah hari ini. Hapus alasan itu dulu kalau ingin menambah ODP, mengirim evidence, atau mencatat rumah.');
        }
    }

    private function deletePhoto(AttendanceOdp $visit): void
    {
        if ($visit->foto && ! str_starts_with($visit->foto, 'http')) {
            Storage::disk(AttendanceService::PHOTO_DISK)->delete($visit->foto);
        }
    }

    /**
     * @param  iterable<mixed>  $values
     * @return list<string>
     */
    private function clean(iterable $values): array
    {
        return collect($values)->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();
    }
}
