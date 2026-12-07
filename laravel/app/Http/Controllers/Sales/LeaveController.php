<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaveRequestForm;
use App\Models\LeaveRequest;
use App\Services\LeaveRejected;
use App\Services\LeaveService;
use App\Support\PicMatcher;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Sales mengajukan dan membatalkan izin sendiri. */
class LeaveController extends Controller
{
    public function __construct(private LeaveService $leaves) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $today = Timezone::nowFor($user->provinsi)->startOfDay();

        return view('izin.sales', [
            'user' => $user,
            'requests' => LeaveRequest::query()->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
                ->orderByDesc('diajukan_pada')->orderByDesc('id')->get(),
            'today' => $today,
            'hasPic' => PicMatcher::split($user->pic) !== [],
            'min' => $today->subDays(LeaveService::PAST_DAYS)->toDateString(),
            'max' => $today->addDays(LeaveService::FUTURE_DAYS)->toDateString(),
        ]);
    }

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

        return redirect()->route('izin.sales')->with('status', "Pengajuan izin {$leave->jumlah_hari} hari dikirim ke PIC {$leave->pic}. Tunggu persetujuannya.");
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
