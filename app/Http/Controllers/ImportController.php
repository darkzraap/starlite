<?php

namespace App\Http\Controllers;

use App\Imports\ImportRegistry;
use App\Imports\ImportRejected;
use App\Imports\ImportService;
use App\Imports\ImportTarget;
use App\Imports\TabularFile;
use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\ImportRun;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Station;
use App\Models\User;
use App\Support\ColumnFilter;
use App\Support\Pagination;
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
        $targetLabels = array_map(fn (ImportTarget $t) => $t->label(), $this->registry->all());
        $runs = ImportRun::query()->with('user')
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'waktu' => ColumnFilter::date('created_at'),
                'data' => ColumnFilter::labels(array_combine(
                    array_values($targetLabels),
                    array_map(fn (string $key) => fn ($q) => $q->where('target', $key), array_keys($targetLabels)),
                )),
                'file' => 'filename',
                'mode' => ColumnFilter::labels([
                    'Tambah dan perbarui' => fn ($q) => $q->where('mode', ImportService::MODE_UPSERT),
                    'Tambah saja' => fn ($q) => $q->where('mode', '!=', ImportService::MODE_UPSERT),
                ]),
                'total' => 'total_rows', 'baru' => 'created_rows', 'diperbarui' => 'updated_rows',
                'dilewati' => 'skipped_rows', 'gagal' => 'failed_rows',
                'oleh' => fn ($q, $term) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', ColumnFilter::like($term))),
            ]))
            ->latest()->latest('id')->paginate(Pagination::PER_PAGE)->withQueryString();

        return view('import.index', [
            'targets' => array_filter($this->registry->all(), fn (ImportTarget $t) => $t->listed()),
            // Riwayat juga memuat impor yang tidak ada di daftar pilihan (mis. ODP dari halaman stasiun).
            'targetLabels' => $targetLabels,
            'selected' => $request->old('target', $request->query('target', 'users')),
            'modes' => ImportService::MODES,
            'runs' => $runs,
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
        $target = $this->registry->find((string) $request->input('target'));
        $data = $request->validate([
            'target' => ['required', Rule::in($this->registry->keys())],
            'mode' => ['required', Rule::in(array_keys(ImportService::MODES))],
            'station' => [Rule::requiredIf((bool) $target?->needsStation()), 'nullable', 'integer', 'exists:stations,id'],
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:20480'],
        ], [
            'file.extensions' => 'File harus berformat Excel (.xlsx) atau .csv.',
        ], [
            'file' => 'file',
            'target' => 'jenis data',
            'station' => 'stasiun',
        ]);

        $token = (string) Str::uuid();
        $extension = strtolower($request->file('file')->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $request->file('file')->storeAs('imports', "{$token}.{$extension}", self::DISK);

        $request->session()->put("imports.{$token}", [
            'target' => $data['target'],
            'mode' => $data['mode'],
            'filename' => $request->file('file')->getClientOriginalName(),
            'ext' => $extension,
            'station_id' => $target->needsStation() ? (int) $data['station'] : null,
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
        // File besar (mis. ODP semua stasiun, puluhan ribu baris) dibaca utuh untuk pratinjau.
        @set_time_limit(600);

        try {
            $file = TabularFile::open($path, $target);
        } catch (\Throwable) {
            $this->discard($request, $token);

            return redirect()->to($target->homeUrl())
                ->with('error', 'File tidak bisa dibaca. Pastikan formatnya Excel (.xlsx) atau CSV.');
        }

        $header = $this->service->headerReport($target, $file);
        $rows = [];
        $limit = ImportService::PREVIEW_LIMIT;
        $positions = $header['index'];

        $actionLabels = ['create' => 'Baru', 'update' => 'Diperbarui', 'skip' => 'Dilewati', 'error' => 'Gagal'];
        $filters = ['baris' => fn (array $r) => $r['line'], 'hasil' => fn (array $r) => $actionLabels[$r['action']] ?? $r['action'], 'keterangan' => fn (array $r) => [...$r['errors'], ...$r['warnings']]];
        foreach ($target->previewColumns() as $i => $column) {
            $filters['c'.$i] = fn (array $r) => $r['cells'][$column];
        }
        $filtering = ColumnFilter::active($request);

        $counts = $this->service->analyze($target, $file, $meta['mode'], function ($line, $attributes, $action, $row) use (&$rows, $limit, $show, $target, $filters, $filtering) {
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
            $item = ['line' => $line, 'action' => $action, 'cells' => $cells, 'errors' => $row->errors, 'warnings' => $row->warnings];
            if ($filtering && ColumnFilter::collection(collect([$item]), $filters)->isEmpty()) {
                return;
            }
            $rows[] = $item;
        });

        return view('import.preview', [
            'token' => $token,
            'meta' => $meta,
            'target' => $target,
            'header' => $header,
            'source' => $file->sourceLabel(),
            'counts' => $counts,
            'rows' => Pagination::of(collect($rows)),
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

        $header = $this->service->headerReport($target, TabularFile::open($path, $target));
        if ($header['missing'] !== []) {
            return back()->with('error', 'Kolom wajib belum ada: '.implode(', ', $header['missing']).'.');
        }
        if ($header['problem'] !== null) {
            return back()->with('error', $header['problem']);
        }

        @set_time_limit(600);
        try {
            $run = $this->service->run($target, $path, $meta['mode'], $meta['filename'], $request->user());
        } catch (ImportRejected $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->discard($request, $token);

        // Impor dari halaman sendiri (ODP per stasiun dan semua stasiun) kembali ke halaman itu.
        if (! $target->listed()) {
            return redirect()->to($target->homeUrl())
                ->with('status', "Impor selesai: {$run->created_rows} baris baru, {$run->updated_rows} diperbarui.");
        }

        return redirect()->route('import.index', ['target' => $target->key()])
            ->with('import_result', $run->id);
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        [$meta, $target] = $this->load($request, $token);
        $this->discard($request, $token);

        return $target ? redirect()->to($target->homeUrl()) : redirect()->route('import.index');
    }

    /** Template CSV kosong dengan header persis seperti sheet lama. Target per stasiun punya template sendiri. */
    public function template(string $target): StreamedResponse
    {
        $importTarget = $this->registry->find($target);
        abort_if($importTarget === null || ! $importTarget->listed(), 404);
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
        $relative = 'imports/'.$token.'.'.($meta['ext'] ?? 'csv');
        $target = $meta ? $this->registry->find($meta['target']) : null;
        if (! $target || ! Storage::disk(self::DISK)->exists($relative)) {
            return [null, null, null];
        }

        if ($target->needsStation()) {
            $station = Station::query()->find($meta['station_id'] ?? 0);
            if (! $station) {
                return [null, null, null];
            }
            $target->withStation($station);
        }

        return [$meta, $target, Storage::disk(self::DISK)->path($relative)];
    }

    private function discard(Request $request, string $token): void
    {
        Storage::disk(self::DISK)->delete(["imports/{$token}.csv", "imports/{$token}.xlsx"]);
        $request->session()->forget("imports.{$token}");
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('import.index')
            ->with('error', 'Pratinjau ini sudah tidak tersedia. Unggah ulang filenya.');
    }
}
