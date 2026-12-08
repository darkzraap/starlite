<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\LocationRules;
use App\Models\AttendanceOdp;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Services\AttendanceRejected;
use App\Services\AttendanceService;
use App\Services\OdpVisitService;
use App\Support\Timezone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Kunjungan ODP sales: pilihan ODP di peta, tambah dan hapus kunjungan, serta kirim evidence. */
class OdpVisitController extends Controller
{
    public function __construct(private OdpVisitService $visits, private AttendanceService $attendance) {}

    /** Titik ODP berkoordinat di stasiun yang dicentang, untuk peta pilihan ODP. */
    public function options(Request $request): JsonResponse
    {
        $names = array_slice(array_filter((array) $request->query('stasiun', []), 'is_string'), 0, 50);
        $odps = $this->visits->selectable($names);

        // ODP yang sudah ada di daftar kunjungan sales lain hari ini tampil tapi tidak bisa dipilih.
        $record = $this->attendance->today($request->user());
        $date = $record?->tanggal->toDateString() ?? Timezone::nowFor($request->user()->provinsi)->toDateString();
        $taken = $this->visits->takenBy($date, $record?->id);

        // Jumlah port per status tiap ODP (satu query), untuk warna titik seperti di ODP Maps.
        $ports = [];
        OdpPort::query()->whereIn('odp_id', $odps->pluck('id'))
            ->selectRaw('odp_id, status, COUNT(*) as total')->groupBy('odp_id', 'status')->get()
            ->each(function ($row) use (&$ports): void {
                $ports[$row->odp_id][$row->status] = (int) $row->total;
            });

        return response()->json([
            'statuses' => OdpPort::STATUSES,
            'points' => $odps->map(fn (Odp $o) => [
                'id' => $o->id,
                'kode' => $o->kode,
                'odc' => $o->odc,
                'stasiun' => $o->station?->nama,
                'lokasi' => collect([$o->kelurahan, $o->kecamatan])->filter()->implode(', '),
                'lat' => $o->latitude,
                'lng' => $o->longitude,
                'ports' => array_combine(OdpPort::STATUSES, array_map(fn (string $s) => $ports[$o->id][$s] ?? 0, OdpPort::STATUSES)),
                'taken_by' => $taken[mb_strtoupper($o->kode)] ?? null,
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['odp_ids' => ['required', 'array', 'max:100'], 'odp_ids.*' => ['integer']], [
            'odp_ids.required' => 'Pilih minimal 1 ODP di peta.',
        ]);
        $record = $this->attendance->today($request->user());
        if (! $record) {
            return back()->with('error', 'Kamu belum clock-in hari ini.');
        }

        try {
            $added = $this->visits->add($request->user(), $record, $data['odp_ids']);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "{$added} ODP ditambahkan ke daftar kunjungan. Kirim evidence di setiap ODP sebelum clock-out.");
    }

    /** Tidak ada kunjungan ODP hari ini: alasan ini membuka clock-out tanpa evidence. */
    public function skip(Request $request): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'min:10', 'max:500']], [], ['alasan' => 'alasan tidak mengunjungi ODP']);
        $record = $this->attendance->today($request->user());
        if (! $record) {
            return back()->with('error', 'Kamu belum clock-in hari ini.');
        }

        try {
            $this->visits->skip($request->user(), $record, $data['alasan']);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Alasan tidak mengunjungi ODP disimpan. Clock-out sudah bisa diproses.');
    }

    public function unskip(Request $request): RedirectResponse
    {
        $record = $this->attendance->today($request->user());
        if (! $record) {
            return back()->with('error', 'Kamu belum clock-in hari ini.');
        }

        try {
            $this->visits->unskip($request->user(), $record);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Alasan dihapus. Kirim evidence minimal 1 ODP sebelum clock-out.');
    }

    public function evidence(Request $request, AttendanceOdp $visit): RedirectResponse
    {
        // Galat ditampilkan sebagai pesan di atas halaman, karena form evidence ada di pop up bersama.
        $validator = Validator::make($request->all(), LocationRules::rules(), LocationRules::messages(), ['foto' => 'foto evidence'] + LocationRules::attributes());
        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        try {
            $visit = $this->visits->sendEvidence($request->user(), $visit, $request->file('foto'), (float) $request->input('lat'), (float) $request->input('lng'));
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Evidence {$visit->kode} terkirim, jarak sekitar {$visit->jarak_m} m dari ODP.");
    }

    public function destroy(Request $request, AttendanceOdp $visit): RedirectResponse
    {
        try {
            $this->visits->remove($request->user(), $visit);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "ODP {$visit->kode} dihapus dari daftar kunjungan.");
    }
}
