<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\GajiService;
use App\Support\ColumnFilter;
use App\Support\GajiCalculator;
use App\Support\Pagination;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Hitung gaji sales per bulan (khusus Admin), berbasis Aktual HC di absensi. */
class GajiController extends Controller
{
    public function __construct(private GajiService $gaji) {}

    public function index(Request $request): View
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $year = (int) $request->query('tahun', $today->year);
        $month = (int) $request->query('bulan', $today->month);
        if ($month < 1 || $month > 12) {
            $month = $today->month;
        }
        $year = min(max($year, 2000), $today->year + 1);

        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = CarbonImmutable::parse($start)->endOfMonth()->toDateString();

        $results = $this->gaji->results($year, $month)->sortBy([
            fn ($a, $b) => $a['belum_bergabung'] <=> $b['belum_bergabung'],
            fn ($a, $b) => $b['total'] <=> $a['total'],
            fn ($a, $b) => strcmp($a['user']->name, $b['user']->name),
        ])->values();

        $active = $results->reject(fn ($r) => $r['belum_bergabung']);
        $label = GajiCalculator::MONTHS[$month - 1].' '.$year;

        $selected = $request->filled('sales')
            ? $results->first(fn ($r) => strcasecmp($r['user']->username, $request->query('sales')) === 0)
            : null;

        // Filter kolom hanya menyaring tabel dan baris totalnya; kartu ringkasan dan teks rekap tetap satu bulan penuh.
        $rows = ColumnFilter::collection($results, [
            'sales' => fn (array $r) => $r['user']->name.' '.$r['user']->username.' '.$r['user']->pic,
            'masuk' => fn (array $r) => $r['user']->tanggal_masuk ? [$r['user']->tanggal_masuk->format('d/m/Y'), $r['user']->tanggal_masuk->translatedFormat('d M Y')] : '',
            'target' => fn (array $r) => $r['belum_bergabung'] ? '' : $r['target'],
            'hc' => fn (array $r) => $r['total_hc'],
            'status' => fn (array $r) => $r['belum_bergabung'] ? 'Belum bergabung' : ($r['capai'] ? 'Capai target' : 'Tidak capai'),
            'dasar' => fn (array $r) => $r['belum_bergabung'] ? '' : GajiCalculator::rupiah($r['gaji_dasar']),
            'tier' => fn (array $r) => $r['tier'] ? ['tier '.$r['tier'], GajiCalculator::rupiah($r['gaji_tier'])] : '',
            'reward' => fn (array $r) => $r['reward'] ? 'Barang '.GajiCalculator::rupiah($r['reward']) : '',
            'total' => fn (array $r) => $r['belum_bergabung'] ? '' : GajiCalculator::rupiah($r['total']),
        ]);

        $minYear = Attendance::query()->min('tanggal');
        $minYear = $minYear ? (int) substr($minYear, 0, 4) : $today->year;

        return view('gaji.index', [
            'year' => $year,
            'month' => $month,
            'years' => range($today->year + 1, min($minYear, $year, $today->year)),
            'label' => $label,
            'isRunning' => $today->format('Y-m') === sprintf('%04d-%02d', $year, $month),
            'results' => Pagination::of($rows),
            'tableSummary' => $this->summary($rows->reject(fn ($r) => $r['belum_bergabung'])),
            'summary' => $this->summary($active),
            'selected' => $selected,
            'izinByDate' => $selected ? $this->leaveDates($selected['user'], $start, $end) : collect(),
            'rekapText' => $this->rekapText($active, $label),
            'today' => $today->toDateString(),
        ]);
    }

    public function updateJoinDate(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->hasRole(Roles::SALES), 404);

        $data = $request->validate(['tanggal_masuk' => ['nullable', 'date_format:Y-m-d']], [], ['tanggal_masuk' => 'tanggal masuk']);
        $user->update(['tanggal_masuk' => $data['tanggal_masuk'] ?? null]);

        return back()->with('status', $user->tanggal_masuk
            ? "Tanggal masuk {$user->name} disimpan: {$user->tanggal_masuk->translatedFormat('d M Y')}."
            : "Tanggal masuk {$user->name} dikosongkan.");
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $active
     * @return array{sales: int, total: int, hc: int, capai: int, tier: array<int, int>, gaji_dasar: int, gaji_tier: int}
     */
    private function summary(Collection $active): array
    {
        return [
            'sales' => $active->count(),
            'total' => $active->sum('total'),
            'hc' => $active->sum('total_hc'),
            'capai' => $active->where('capai', true)->count(),
            'tier' => [1 => $active->where('tier', 1)->count(), 2 => $active->where('tier', 2)->count(), 3 => $active->where('tier', 3)->count()],
            'gaji_dasar' => $active->sum('gaji_dasar'),
            'gaji_tier' => $active->sum('gaji_tier'),
        ];
    }

    /** @return Collection<string, string> tanggal => status (Approved menang atas Pending) */
    private function leaveDates(User $user, string $start, string $end): Collection
    {
        $map = collect();
        LeaveRequest::query()->whereRaw('LOWER(username) = ?', [strtolower($user->username)])
            ->whereIn('status', ['Approved', 'Pending'])->get()
            ->each(function (LeaveRequest $l) use ($map, $start, $end) {
                foreach ($l->tanggal_izin ?? [] as $d) {
                    if ($d >= $start && $d <= $end && ($l->status === 'Approved' || ! $map->has($d))) {
                        $map[$d] = $l->status;
                    }
                }
            });

        return $map;
    }

    private function rekapText(Collection $rows, string $label): string
    {
        $text = "*REKAP GAJI SALES - {$label}*\n\n";
        foreach ($rows->sortByDesc('total')->values() as $i => $r) {
            $text .= ($i + 1).". *{$r['user']->name}* (PIC ".($r['user']->pic ?: '-').")\n   HC {$r['total_hc']}/{$r['target']} ".($r['capai'] ? 'capai' : 'tidak capai')
                .($r['tier'] ? " | Tier {$r['tier']}" : '').' = *'.GajiCalculator::rupiah($r['total']).'*'
                .($r['reward'] ? ' + barang '.GajiCalculator::rupiah($r['reward']) : '')."\n";
        }

        return $text."\n*TOTAL: ".GajiCalculator::rupiah($rows->sum('total')).'*';
    }
}
