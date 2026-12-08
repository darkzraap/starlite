<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Services\LeaveRejected;
use App\Services\LeaveService;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Persetujuan izin oleh PIC dan Admin; akun dengan hak "Lihat semua izin" hanya melihat. */
class LeaveManagementController extends Controller
{
    public const FILTERS = ['Pending' => 'Menunggu', 'Approved' => 'Disetujui', 'Rejected' => 'Ditolak', 'Cancelled' => 'Dibatalkan'];

    public function __construct(private LeaveService $leaves) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();
        $status = array_key_exists((string) $request->query('status'), self::FILTERS) ? $request->query('status') : null;
        $search = trim((string) $request->query('q'));

        $all = $this->leaves->visibleTo($viewer);
        $counts = $all->countBy('status');

        $rows = $all
            ->when($status, fn ($c) => $c->where('status', $status))
            ->when($search !== '', fn ($c) => $c->filter(fn (LeaveRequest $l) => str_contains(
                mb_strtolower($l->nama_sales.' '.$l->username.' '.$l->pic.' '.$l->jenis.' '.$l->keterangan),
                mb_strtolower($search),
            )))
            ->values();

        $rows = ColumnFilter::collection($rows, [
            'sales' => fn (LeaveRequest $l) => $l->nama_sales.' '.$l->username,
            'pic' => fn (LeaveRequest $l) => $l->pic,
            'jenis' => fn (LeaveRequest $l) => $l->jenis,
            // Tanggal tampil sebagai "07 Des"; tanggal asli (2026-12-07) ikut dicari.
            'tanggal' => fn (LeaveRequest $l) => collect($l->tanggal_izin ?? [])
                ->flatMap(fn ($d) => [$d, CarbonImmutable::parse($d)->translatedFormat('d M'), CarbonImmutable::parse($d)->format('d/m/Y')])->all(),
            'hari' => fn (LeaveRequest $l) => $l->jumlah_hari,
            'keterangan' => fn (LeaveRequest $l) => $l->keterangan.' '.$l->diproses_oleh.' '.$l->catatan,
            'status' => fn (LeaveRequest $l) => self::FILTERS[$l->status] ?? 'Menunggu',
        ]);

        return view('izin.index', [
            'rows' => Pagination::of($rows),
            'counts' => $counts,
            'total' => $all->count(),
            'status' => $status,
            'search' => $search,
            'canApprove' => $viewer->can('izin.approve'),
            'canManage' => $viewer->can('izin.manage'),
            'isAdmin' => $viewer->can('izin.manage'),
        ]);
    }

    public function decide(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['Approved', 'Rejected', 'Pending'])],
            'catatan' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $message = $this->leaves->decide($request->user(), $leave, $data['keputusan'], $data['catatan'] ?? null);
        } catch (LeaveRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $message);
    }

    public function destroy(LeaveRequest $leave): RedirectResponse
    {
        $leave->delete();

        return back()->with('status', "Data izin {$leave->nama_sales} dihapus.");
    }
}
