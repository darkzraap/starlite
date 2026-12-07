<?php

namespace App\Imports;

use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Membaca file CSV atau Excel untuk satu target, lalu menyusun pratinjau atau menjalankan impor.
 * Pratinjau dan impor memakai alur yang sama (analyze), jadi angka di pratinjau
 * sama dengan yang benar-benar terjadi saat impor.
 */
final class ImportService
{
    public const MODE_UPSERT = 'upsert';

    public const MODE_INSERT_ONLY = 'insert-only';

    public const MODES = [
        self::MODE_UPSERT => 'Tambah baru dan perbarui yang sudah ada',
        self::MODE_INSERT_ONLY => 'Tambah baru saja, lewati yang sudah ada',
    ];

    /** Jumlah baris pratinjau yang ditampilkan di layar. */
    public const PREVIEW_LIMIT = 200;

    public function headerReport(ImportTarget $target, TabularFile $file): array
    {
        $headers = $file->headers();
        $found = array_map(Column::normalize(...), $headers);
        $columns = [];
        $index = [];
        foreach ($target->columns() as $column) {
            $position = null;
            foreach ($column->keys() as $key) {
                $hit = array_search($key, $found, true);
                if ($hit !== false) {
                    $position = $hit;
                    break;
                }
            }
            $columns[] = ['column' => $column, 'header' => $position === null ? null : $headers[$position]];
            if ($position !== null) {
                $index[$column->name] = $position;
            }
        }

        $known = array_values($index);
        $ignored = [];
        foreach ($headers as $i => $header) {
            if (! in_array($i, $known, true) && $header !== '') {
                $ignored[] = $header;
            }
        }

        $missing = array_values(array_map(
            fn ($c) => $c['column']->name,
            array_filter($columns, fn ($c) => $c['column']->required && $c['header'] === null),
        ));

        $problem = $target->checkFile($file);

        return compact('columns', 'index', 'ignored', 'missing', 'problem');
    }

    /**
     * @param  callable(int $line, ?array $attributes, string $action, RowContext $row, ?Model $existing): void  $each
     * @return array{total:int, create:int, update:int, skip:int, error:int, warning:int}
     */
    public function analyze(ImportTarget $target, TabularFile $file, string $mode, callable $each): array
    {
        $report = $this->headerReport($target, $file);
        $counts = ['total' => 0, 'create' => 0, 'update' => 0, 'skip' => 0, 'error' => 0, 'warning' => 0];
        if ($report['missing'] !== [] || $report['problem'] !== null) {
            return $counts;
        }

        $target->boot();
        $seen = [];

        foreach ($file->rows() as $line => $cells) {
            $counts['total']++;
            $mapped = [];
            foreach ($report['index'] as $name => $position) {
                $mapped[$name] = $cells[$position] ?? '';
            }

            $row = new RowContext($line, $mapped);
            $attributes = $target->parse($row);
            $action = 'error';
            $existing = null;

            if ($attributes !== null) {
                $key = $target->rowKey($attributes);
                if (isset($seen[$key])) {
                    $row->errors[] = "Duplikat dengan baris {$seen[$key]} di file ini";
                    $attributes = null;
                } else {
                    $seen[$key] = $line;
                    $existing = $target->findExisting($attributes);
                    $action = $existing === null ? 'create' : ($mode === self::MODE_UPSERT ? 'update' : 'skip');
                }
            }

            $counts[$action]++;
            if ($row->warnings !== [] && $action !== 'error') {
                $counts['warning']++;
            }
            $each($line, $attributes, $action, $row, $existing);
        }

        return $counts;
    }

    /** Menjalankan impor dalam satu transaksi: semua baris valid masuk, atau tidak sama sekali. */
    public function run(ImportTarget $target, string $path, string $mode, string $filename, ?User $by): ImportRun
    {
        $file = TabularFile::open($path, $target);

        return DB::transaction(function () use ($target, $file, $mode, $filename, $by) {
            $counts = $this->analyze($target, $file, $mode, function ($line, $attributes, $action, $row, $existing) use ($target) {
                if ($action === 'create' || $action === 'update') {
                    $target->save($attributes, $existing);
                }
            });

            if ($target->allOrNothing() && $counts['error'] > 0) {
                throw new ImportRejected("{$counts['error']} baris gagal, tidak ada data yang disimpan. Perbaiki file lalu unggah ulang.");
            }

            return ImportRun::query()->create([
                'user_id' => $by?->id,
                'target' => $target->key(),
                'filename' => $filename,
                'mode' => $mode,
                'total_rows' => $counts['total'],
                'created_rows' => $counts['create'],
                'updated_rows' => $counts['update'],
                'skipped_rows' => $counts['skip'],
                'failed_rows' => $counts['error'],
            ]);
        });
    }
}
