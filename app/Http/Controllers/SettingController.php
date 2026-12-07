<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('settings.edit', [
            'maxClockIn' => Setting::value(Setting::MAX_CLOCK_IN),
            'minClockOut' => Setting::value(Setting::MIN_CLOCK_OUT),
            'odpRadius' => Setting::value(Setting::ODP_RADIUS),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'max_clock_in' => ['required', 'date_format:H:i'],
            'min_clock_out' => ['required', 'date_format:H:i', 'after:max_clock_in'],
            'odp_radius' => ['required', 'integer', 'min:10', 'max:1000'],
        ], [], [
            'max_clock_in' => 'batas clock-in',
            'min_clock_out' => 'minimal clock-out',
            'odp_radius' => 'jarak maksimal evidence ODP',
        ]);

        Setting::put(Setting::MAX_CLOCK_IN, $data['max_clock_in']);
        Setting::put(Setting::MIN_CLOCK_OUT, $data['min_clock_out']);
        Setting::put(Setting::ODP_RADIUS, (string) $data['odp_radius']);

        return back()->with('status', "Jam kerja disimpan: batas clock-in {$data['max_clock_in']}, minimal clock-out {$data['min_clock_out']}, jarak evidence ODP {$data['odp_radius']} m.");
    }
}
