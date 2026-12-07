<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaveRequestForm;
use App\Models\LeaveRequest;
use App\Services\LeaveRejected;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sales mengajukan dan membatalkan izin sendiri. */
class LeaveController extends Controller
{
    public function __construct(private LeaveService $leaves) {}

    public function store(LeaveRequestForm $request): RedirectResponse
    {
        $data = $request->validated();
        $from = CarbonImmutable::parse($data['dari']);
        $to = CarbonImmutable::parse($data['sampai'] ?? $data['dari']);

        if ($from->diffInDays($to) >= LeaveService::MAX_DAYS) {
            return back()->withInput()->with('error', 'Maksimal '.LeaveService::MAX_DAYS.' hari dalam satu pengajuan izin.');
        }

        $dates = [];
        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $dates[] = $d->toDateString();
        }

        try {
            $leave = $this->leaves->submit($request->user(), $dates, $data['jenis'], $data['keterangan']);
        } catch (LeaveRejected $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('clock.show')->with('status', "Pengajuan izin {$leave->jumlah_hari} hari dikirim ke PIC {$leave->pic}. Tunggu persetujuannya.");
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        try {
            $this->leaves->cancel($request->user(), $leave);
        } catch (LeaveRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Pengajuan izin dibatalkan.');
    }
}
