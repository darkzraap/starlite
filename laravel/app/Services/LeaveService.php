<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\PicMatcher;
use App\Support\Roles;
use App\Support\SalesScope;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Pengajuan dan persetujuan izin, dipindahkan dari submitIzinRequest, cancelIzinRequest,
 * processIzinByPic, adminSetIzinStatus, dan adminDeleteIzin di Code.gs.
 */
class LeaveService
{
    public const MAX_DAYS = 31;

    public const PAST_DAYS = 7;

    public const FUTURE_DAYS = 90;

    /**
     * @param  list<string>  $dates  tanggal Y-m-d
     */
    public function submit(User $user, array $dates, string $jenis, string $keterangan): LeaveRequest
    {
        if (PicMatcher::split($user->pic) === []) {
            throw new LeaveRejected('Kamu belum memiliki PIC. Hubungi Admin untuk menetapkan PIC sebelum mengajukan izin.');
        }

        $dates = collect($dates)->unique()->sort()->values();
        if ($dates->isEmpty()) {
            throw new LeaveRejected('Pilih minimal 1 tanggal izin.');
        }
        if ($dates->count() > self::MAX_DAYS) {
            throw new LeaveRejected('Maksimal '.self::MAX_DAYS.' hari dalam satu pengajuan izin.');
        }

        // Rentang diukur dari hari ini di zona waktu provinsi sales.
        $today = Timezone::nowFor($user->provinsi)->startOfDay();
        $min = $today->subDays(self::PAST_DAYS)->toDateString();
        $max = $today->addDays(self::FUTURE_DAYS)->toDateString();
        $outside = $dates->filter(fn ($d) => $d < $min || $d > $max);
        if ($outside->isNotEmpty()) {
            throw new LeaveRejected("Tanggal di luar rentang yang diizinkan ({$min} s/d {$max}): ".$outside->implode(', '));
        }

        $username = strtolower($user->username);

        $clash = LeaveRequest::query()
            ->whereRaw('LOWER(username) = ?', [$username])
            ->whereIn('status', ['Pending', 'Approved'])
            ->get()
            ->flatMap(fn (LeaveRequest $l) => $l->tanggal_izin ?? [])
            ->intersect($dates)->unique()->sort();
        if ($clash->isNotEmpty()) {
            throw new LeaveRejected('Tanggal berikut sudah ada di pengajuan izin lain (menunggu atau disetujui): '.$clash->implode(', '));
        }

        $attended = Attendance::query()
            ->whereRaw('LOWER(username) = ?', [$username])
            ->where(function ($q) use ($dates) {
                foreach ($dates as $d) {
                    $q->orWhereDate('tanggal', $d);
                }
            })
            ->get()->map(fn (Attendance $a) => $a->tanggal->toDateString())->unique()->sort();
        if ($attended->isNotEmpty()) {
            throw new LeaveRejected('Kamu sudah clock-in pada tanggal: '.$attended->implode(', ').'. Hapus tanggal tersebut dari pengajuan.');
        }

        $now = CarbonImmutable::now('Asia/Jakarta');

        return LeaveRequest::query()->create([
            'legacy_id' => $this->newId($now),
            'user_id' => $user->id,
            'diajukan_pada' => $now,
            'username' => $user->username,
            'nama_sales' => $user->name,
            'pic' => $user->pic,
            'stasiun' => $user->stasiun,
            'provinsi' => $user->provinsi,
            'tanggal_izin' => $dates->all(),
            'jumlah_hari' => $dates->count(),
            'jenis' => in_array($jenis, LeaveRequest::JENIS, true) ? $jenis : 'Izin Pribadi',
            'keterangan' => $keterangan,
            'status' => 'Pending',
            'riwayat' => $this->log('', "Diajukan oleh {$user->name} ({$dates->count()} hari), menunggu persetujuan PIC {$user->pic}"),
        ]);
    }

    public function cancel(User $user, LeaveRequest $leave): void
    {
        if (strcasecmp($leave->username, $user->username) !== 0) {
            throw new LeaveRejected('Kamu tidak berhak membatalkan izin ini.');
        }
        if ($leave->status !== 'Pending') {
            throw new LeaveRejected('Hanya pengajuan yang masih menunggu yang bisa dibatalkan.');
        }

        $leave->update([
            'status' => 'Cancelled',
            'riwayat' => $this->log($leave->riwayat, "Dibatalkan oleh {$user->name}"),
        ]);
    }

    /**
     * Admin dan Super Admin boleh mengubah ke status apa saja (termasuk reset ke Pending).
     * PIC hanya menyetujui atau menolak pengajuan Pending milik sales di bawahnya.
     */
    public function decide(User $actor, LeaveRequest $leave, string $decision, ?string $note): string
    {
        $isAdmin = $actor->hasRole(Roles::ADMIN) || $actor->isSuperAdmin();
        $note = mb_substr(trim((string) $note), 0, 300);
        $from = $leave->status;

        if (! $isAdmin) {
            if (! in_array($decision, ['Approved', 'Rejected'], true)) {
                throw new LeaveRejected('Keputusan tidak valid.');
            }
            if (! $this->visibleToPic($leave, $actor->picName())) {
                throw new LeaveRejected('Izin ini bukan milik sales di bawah PIC kamu.');
            }
            if ($from !== 'Pending') {
                throw new LeaveRejected('Izin ini sudah diproses sebelumnya. Hubungi Admin jika perlu diubah.');
            }
        }

        if ($decision === 'Pending') {
            $leave->update([
                'status' => 'Pending', 'diproses_oleh' => null, 'diproses_pada' => null, 'catatan' => null,
                'riwayat' => $this->log($leave->riwayat, "DIRESET ke Menunggu oleh Admin {$actor->name} (sebelumnya: {$from})".($note ? " — {$note}" : '')),
            ]);

            return 'Status izin direset ke Menunggu. PIC dapat memprosesnya kembali.';
        }

        $label = $decision === 'Approved' ? 'DISETUJUI' : 'DITOLAK';
        $by = ($isAdmin ? 'Admin ' : 'PIC ').$actor->name;
        $line = $isAdmin
            ? "Diubah menjadi {$label} oleh {$by} (sebelumnya: {$from})"
            : "{$label} oleh {$by}";

        $leave->update([
            'status' => $decision,
            'diproses_oleh' => $by,
            'diproses_pada' => CarbonImmutable::now('Asia/Jakarta'),
            'catatan' => $note ?: null,
            'riwayat' => $this->log($leave->riwayat, $line.($note ? " — Catatan: {$note}" : '')),
        ]);

        return "Izin {$leave->nama_sales} ({$leave->jumlah_hari} hari) ".strtolower($label).'.';
    }

    /**
     * Izin yang boleh dilihat viewer: semua untuk Admin, Site Manager, Super Admin;
     * PIC hanya yang PIC-nya cocok saat diajukan atau PIC sales saat ini.
     *
     * @return Collection<int, LeaveRequest>
     */
    public function visibleTo(User $viewer, ?string $status = null): Collection
    {
        $leaves = LeaveRequest::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('diajukan_pada')->orderByDesc('id')
            ->get();

        if (! SalesScope::isLimited($viewer)) {
            return $leaves;
        }

        $picName = $viewer->picName();

        return $leaves->filter(fn (LeaveRequest $l) => $this->visibleToPic($l, $picName, $this->currentPics()))->values();
    }

    public function visibleToPic(LeaveRequest $leave, ?string $picName, ?array $currentPics = null): bool
    {
        if (PicMatcher::matches($leave->pic, $picName)) {
            return true;
        }
        $current = ($currentPics ?? $this->currentPics())[strtolower($leave->username)] ?? '';

        return PicMatcher::matches($current, $picName);
    }

    /** @var array<string, string>|null */
    private ?array $pics = null;

    /** PIC terkini tiap sales (username huruf kecil), karena sales bisa dipindah PIC setelah mengajukan. */
    private function currentPics(): array
    {
        return $this->pics ??= User::query()->pluck('pic', 'username')
            ->mapWithKeys(fn ($pic, $username) => [strtolower($username) => (string) $pic])->all();
    }

    private function newId(CarbonImmutable $now): string
    {
        do {
            $id = 'IZN-'.$now->format('ymdHis').'-'.random_int(100, 999);
        } while (LeaveRequest::query()->where('legacy_id', $id)->exists());

        return $id;
    }

    private function log(?string $previous, string $line): string
    {
        $entry = '['.CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s').'] '.$line;

        return trim((string) $previous) !== '' ? trim($previous)."\n".$entry : $entry;
    }

    /** Data kartu izin di halaman Absen sales: riwayat pengajuan dan batas tanggal yang diterima. */
    public function dashboard(User $user): array
    {
        $today = Timezone::nowFor($user->provinsi)->startOfDay();

        return [
            'izinRequests' => LeaveRequest::query()->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
                ->orderByDesc('diajukan_pada')->orderByDesc('id')->get(),
            'izinToday' => $today,
            'hasPic' => PicMatcher::split($user->pic) !== [],
            'izinMin' => $today->subDays(self::PAST_DAYS)->toDateString(),
            'izinMax' => $today->addDays(self::FUTURE_DAYS)->toDateString(),
        ];
    }
}
