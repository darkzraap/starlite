<?php

namespace App\Http\Controllers;

use App\Imports\CsvFile;
use App\Imports\ImportRegistry;
use App\Imports\ImportService;
use App\Imports\ImportTarget;
use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\ImportRun;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Station;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use League\Csv\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Impor CSV hasil ekspor sheet lama (File > Download > CSV di Google Sheets) ke database.
 * Alurnya tiga langkah: unggah, periksa pratinjau, lalu impor. Tidak ada yang ditulis ke
 * database sebelum admin menekan tombol impor di halaman pratinjau.
 */
class ImportController extends Controller
{
    private const DISK = 'local';

    public function __construct(private ImportRegistry $registry, private ImportService $service) {}

    public function index(Request $request): View
    {
        return view('import.index', [
            'targets' => $this->registry->all(),
            'selected' => $request->old('target', $request->query('target', 'users')),
            'modes' => ImportService::MODES,
            'runs' => ImportRun::query()->with('user')->latest()->limit(30)->get(),
            'result' => ImportRun::query()->find(session('import_result')),
            'existing' => [
                'users' => User::query()->count(),
                'stations' => Station::query()->count(),
                'settings' => Setting::query()->count(),
                'attendances' => Attendance::query()->count(),
                'gps-tracks' => GpsTrack::query()->count(),
                'leave-requests' => LeaveRequest::query()->count(),
            ],
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target' => ['required', Rule::in($this->registry->keys())],
            'mode' => ['required', Rule::in(array_keys(ImportService::MODES))],
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:20480'],
        ], [
            'file.extensions' => 'File harus berformat .csv. Di Google Sheets: File > Download > Comma-separated values.',
        ], [
            'file' => 'file CSV',
            'target' => 'jenis data',
        ]);

        $token = (string) Str::uuid();
        $request->file('file')->storeAs('imports', "{$token}.csv", self::DISK);

        $request->session()->put("imports.{$token}", [
            'target' => $data['target'],
            'mode' => $data['mode'],
            'filename' => $request->file('file')->getClientOriginalName(),
        ]);

        return redirect()->route('import.preview', $token);
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        [$meta, $target, $path] = $this->load($request, $token);
        if (! $meta) {
            return $this->expired();
        }

        if ($request->has('mode') && array_key_exists($request->query('mode'), ImportService::MODES)) {
            $meta['mode'] = $request->query('mode');
            $request->session()->put("imports.{$token}.mode", $meta['mode']);
        }

        $show = in_array($request->query('show'), ['error', 'warning'], true) ? $request->query('show') : 'all';

        try {
            $csv = new CsvFile($path);
        } catch (\Throwable) {
            return redirect()->route('import.index', ['target' => $meta['target']])
                ->with('error', 'File tidak bisa dibaca sebagai CSV. Pastikan file diekspor sebagai CSV, bukan XLSX.');
        }

        $header = $this->service->headerReport($target, $csv);
        $rows = [];
        $limit = ImportService::PREVIEW_LIMIT;
        $positions = $header['index'];

        $counts = $this->service->analyze($target, $csv, $meta['mode'], function ($line, $attributes, $action, $row) use (&$rows, $limit, $show, $target) {
            $matches = match ($show) {
                'error' => $action === 'error',
                'warning' => $action !== 'error' && $row->warnings !== [],
                default => true,
            };
            if (! $matches || count($rows) >= $limit) {
                return;
            }
            $cells = [];
            foreach ($target->previewColumns() as $column) {
                $cells[$column] = $row->raw($column);
            }
            $rows[] = ['line' => $line, 'action' => $action, 'cells' => $cells, 'errors' => $row->errors, 'warnings' => $row->warnings];
        });

        return view('import.preview', [
            'token' => $token,
            'meta' => $meta,
            'target' => $target,
            'header' => $header,
            'delimiter' => $csv->delimiter,
            'counts' => $counts,
            'rows' => $rows,
            'show' => $show,
            'limit' => $limit,
            'positions' => $positions,
            'modes' => ImportService::MODES,
        ]);
    }

    public function commit(Request $request, string $token): RedirectResponse
    {
        [$meta, $target, $path] = $this->load($request, $token);
        if (! $meta) {
            return $this->expired();
        }

        $header = $this->service->headerReport($target, new CsvFile($path));
        if ($header['missing'] !== []) {
            return back()->with('error', 'Kolom wajib belum ada: '.implode(', ', $header['missing']).'.');
        }

        $run = $this->service->run($target, $path, $meta['mode'], $meta['filename'], $request->user());
        $this->discard($request, $token);

        return redirect()->route('import.index', ['target' => $target->key()])
            ->with('import_result', $run->id);
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $target = $request->session()->get("imports.{$token}.target");
        $this->discard($request, $token);

        return redirect()->route('import.index', ['target' => $target]);
    }

    /** Template CSV kosong dengan header persis seperti sheet lama. */
    public function template(string $target): StreamedResponse
    {
        $importTarget = $this->registry->find($target) ?? abort(404);
        $headers = array_map(fn ($c) => $c->name, $importTarget->columns());

        return response()->streamDownload(function () use ($headers) {
            $writer = Writer::fromString();
            $writer->insertOne($headers);
            echo $writer->toString();
        }, 'template-'.strtolower($importTarget->sheetName()).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: ?array, 1: ?ImportTarget, 2: ?string} */
    private function load(Request $request, string $token): array
    {
        $meta = $request->session()->get("imports.{$token}");
        $relative = "imports/{$token}.csv";
        if (! $meta || ! Storage::disk(self::DISK)->exists($relative)) {
            return [null, null, null];
        }

        return [$meta, $this->registry->find($meta['target']), Storage::disk(self::DISK)->path($relative)];
    }

    private function discard(Request $request, string $token): void
    {
        Storage::disk(self::DISK)->delete("imports/{$token}.csv");
        $request->session()->forget("imports.{$token}");
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('import.index')
            ->with('error', 'Pratinjau ini sudah tidak tersedia. Unggah ulang file CSV-nya.');
    }
}
