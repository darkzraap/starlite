<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceRejected;
use App\Services\ManualAttendanceService;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ManualAttendanceController extends Controller
{
    public function __construct(private ManualAttendanceService $manual) {}

    public function index(): View
    {
        return view('attendance.manual', [
            'sales' => User::query()->whereHas('roles', fn ($q) => $q->where('name', Roles::SALES))->orderBy('name')->get(['id', 'name', 'username', 'stasiun']),
            'recent' => Attendance::query()
                ->where(fn ($q) => $q->where('koordinat_in', 'like', 'MANUAL%')->orWhere('koordinat_out', 'like', 'MANUAL%'))
                ->tap(fn ($q) => ColumnFilter::query($q, [
                    'tanggal' => ColumnFilter::date('tanggal'),
                    'sales' => ['nama_sales', 'username'],
                    'masuk' => 'jam_in',
                    'pulang' => 'jam_out',
                    'keterangan' => ['koordinat_in', 'koordinat_out'],
                ]))
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(Pagination::PER_PAGE)->withQueryString(),
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Dua formulir di satu halaman: galat dipisah per formulir (kantong in / out).
        $data = $request->validateWithBag($request->input('type') === 'OUT' ? 'out' : 'in', [
            'type' => ['required', Rule::in(['IN', 'OUT'])],
            'user_id' => ['required', Rule::exists('users', 'id')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jam' => ['required', 'date_format:H:i'],
            'alasan' => ['required', 'string', 'min:3', 'max:200'],
            'stasiun' => ['nullable', 'string', 'max:255'],
            'visit_kemana' => ['nullable', 'string', 'max:255'],
            'target_visit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'target_closing_hc' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'aktual_wo' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'aktual_hc' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'pending_wo' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'cid' => ['nullable', 'string', 'max:2000'],
            'odp' => ['nullable', 'string', 'max:3000'],
            'alasan_odp' => ['nullable', 'string', 'max:500'],
        ], [], ['odp' => 'kode ODP', 'alasan_odp' => 'alasan tidak mengunjungi ODP', 'user_id' => 'sales', 'alasan' => 'alasan input manual', 'jam' => 'jam', 'tanggal' => 'tanggal']);

        $sales = User::query()->findOrFail($data['user_id']);
        if (! $sales->hasRole(Roles::SALES)) {
            return back()->withInput()->with('error', 'Akun sales tidak ditemukan.');
        }

        try {
            $record = $data['type'] === 'IN'
                ? $this->manual->clockIn($request->user(), $sales, $data)
                : $this->manual->clockOut($request->user(), $sales, $data);
        } catch (AttendanceRejected $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $label = $data['type'] === 'IN' ? 'Clock-in' : 'Clock-out';
        $extra = $data['type'] === 'IN' ? ($record->status_in === 'Late' ? ' (terlambat)' : ' (tepat waktu)') : ' • HC '.($record->aktual_hc ?? 0);

        return back()->with('status', "{$label} manual {$sales->name} tersimpan: {$data['tanggal']} {$data['jam']}{$extra}.");
    }
}
