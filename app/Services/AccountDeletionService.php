<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menghapus akun beserta semua datanya: absensi, jejak GPS, pengajuan izin, dan file foto.
 * Izin milik sales lain yang pernah diproses akun ini tidak ikut dihapus.
 * Foto lama berupa link Google Drive hanya hilang link-nya, file di Drive tidak tersentuh.
 */
class AccountDeletionService
{
    /**
     * @return int jumlah baris absensi yang terhapus
     */
    public function delete(User $user): int
    {
        $username = mb_strtolower($user->username);
        $owned = fn ($query) => $query->where('user_id', $user->id)->orWhereRaw('LOWER(username) = ?', [$username]);

        $records = Attendance::query()->where($owned)->get(['id', 'legacy_id', 'foto_in', 'foto_out']);
        $photos = $records->flatMap(fn (Attendance $a) => [$a->foto_in, $a->foto_out])
            ->filter(fn (?string $path) => filled($path) && ! str_starts_with($path, 'http'))
            ->unique()
            ->values();

        DB::transaction(function () use ($user, $username, $owned, $records) {
            GpsTrack::query()->whereRaw('LOWER(username) = ?', [$username])
                ->orWhereIn('attendance_legacy_id', $records->pluck('legacy_id'))
                ->delete();
            Attendance::query()->whereKey($records->modelKeys())->delete();
            LeaveRequest::query()->where($owned)->delete();
            $user->delete();
        });

        // File dihapus setelah database berhasil, supaya transaksi yang gagal tidak meninggalkan baris tanpa foto.
        $this->deletePhotos($user, $photos);

        return $records->count();
    }

    /**
     * @param  Collection<int, string>  $photos
     */
    private function deletePhotos(User $user, Collection $photos): void
    {
        $disk = Storage::disk(AttendanceService::PHOTO_DISK);
        $disk->delete($photos->reject(fn (string $path) => $this->isReferenced($path))->all());

        // Folder dua username bisa sama setelah karakter khusus diganti, jadi folder yang masih dipakai dibiarkan.
        $usedByOthers = User::query()->pluck('username')
            ->map(fn (string $name) => mb_strtolower(AttendanceService::photoFolder($name)));

        $photos->map(fn (string $path) => implode('/', array_slice(explode('/', $path), 0, 2)))
            ->push(AttendanceService::photoFolder($user->username))
            ->unique()
            ->filter(fn (string $folder) => preg_match('#^absensi/(?!\.{1,2}$)[^/]+$#', $folder) === 1)
            ->reject(fn (string $folder) => $usedByOthers->contains(mb_strtolower($folder)) || $this->isReferenced($folder.'/%'))
            ->each(fn (string $folder) => $disk->deleteDirectory($folder));
    }

    private function isReferenced(string $pattern): bool
    {
        return Attendance::query()->where('foto_in', 'like', $pattern)->orWhere('foto_out', 'like', $pattern)->exists();
    }
}
