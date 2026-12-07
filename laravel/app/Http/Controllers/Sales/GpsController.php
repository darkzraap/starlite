<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Services\AttendanceRejected;
use App\Services\GpsTrackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Penerima titik rute GPS yang dikirim HP sales selama bekerja. */
class GpsController extends Controller
{
    public function __construct(private GpsTrackService $gps) {}

    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'absen' => ['required', 'string', 'max:40'],
            'status' => ['required', Rule::in(['CONNECTED', 'DISCONNECTED'])],
            'points' => ['present', 'array', 'max:200'],
            'points.*.type' => ['required', Rule::in(GpsTrackService::TYPES)],
            'points.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'points.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'points.*.time' => ['required', 'string', 'max:8'],
            'points.*.acc' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'points.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $track = $this->gps->sync($request->user(), $data['absen'], $data['points'], $data['status']);
        } catch (AttendanceRejected $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'status' => $track->status_koneksi,
            'titik' => $track->total_titik,
            'km' => (float) $track->total_jarak_km,
        ]);
    }
}
