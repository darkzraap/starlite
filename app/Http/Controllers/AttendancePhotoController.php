<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Services\AttendanceService;
use App\Support\SalesScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto selfie disimpan di disk privat, jadi hanya bisa dilihat lewat route ini:
 * oleh sales pemiliknya, atau oleh pemantau yang boleh melihat sales tersebut.
 * Foto lama (link Google Drive) dialihkan ke link aslinya.
 */
class AttendancePhotoController extends Controller
{
    public function __invoke(Request $request, Attendance $attendance, string $type): Response
    {
        $this->authorizeView($request, $attendance);

        $path = $type === 'out' ? $attendance->foto_out : $attendance->foto_in;
        abort_if(blank($path), 404);

        if (str_starts_with($path, 'http')) {
            // Halaman Drive tidak bisa dipasang di <img>, jadi pratinjau memakai alamat thumbnail Drive.
            if ($request->boolean('preview') && preg_match('#drive\.google\.com/(?:file/d/|(?:open|uc)\?(?:[^\#]*&)?id=)([\w-]+)#', $path, $match)) {
                return redirect()->away('https://drive.google.com/thumbnail?id='.$match[1].'&sz=w1000');
            }

            return redirect()->away($path);
        }

        return $this->stored($path);
    }

    /** Foto evidence kunjungan ODP, dengan aturan akses yang sama dengan foto absen. */
    public function odp(Request $request, AttendanceOdp $visit): Response
    {
        $this->authorizeView($request, $visit->attendance);
        abort_if(blank($visit->foto), 404);

        return $this->stored($visit->foto);
    }

    private function authorizeView(Request $request, Attendance $attendance): void
    {
        $viewer = $request->user();
        $isOwner = strcasecmp($attendance->username, $viewer->username) === 0;
        $canMonitor = $viewer->can('dashboard.view') && (
            ! SalesScope::isLimited($viewer)
            || SalesScope::for($viewer)->contains(fn ($s) => strcasecmp($s->username, $attendance->username) === 0)
        );
        abort_unless($isOwner || $canMonitor, 403);
    }

    private function stored(string $path): Response
    {
        $disk = Storage::disk(AttendanceService::PHOTO_DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
