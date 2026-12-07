@php
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $importable = $counts['create'] + $counts['update'];
    $actionBadge = [
        'create' => ['ui-badge-sky', 'Baru'],
        'update' => ['', 'Diperbarui'],
        'skip' => ['', 'Dilewati'],
        'error' => ['ui-badge-belum', 'Gagal'],
    ];
    $blocked = $header['missing'] !== [] || $header['problem'] !== null;
    $rejected = $target->allOrNothing() && $counts['error'] > 0;
@endphp
<x-layouts.app title="Pratinjau impor {{ $target->label() }}" breadcrumb="{{ $target->needsStation() ? 'Jaringan / ODP Track' : 'Migrasi / Impor Data' }}">
    <section class="ui-card" aria-labelledby="fileTitle">
        <div class="ui-card-head flex-wrap">
            <div class="min-w-0">
                <h2 id="fileTitle" class="ui-card-title truncate"><span class="mono">{{ $meta['filename'] }}</span></h2>
                <p class="ui-card-sub">Data {{ $target->label() }} (sheet <span class="mono">{{ $target->sheetName() }}</span>), {{ $source }}, {{ count($header['index']) }} dari {{ count($target->columns()) }} kolom dikenali</p>
            </div>
            <div class="flex flex-wrap gap-1.5" role="group" aria-label="Mode impor">
                @foreach ($modes as $value => $label)
                    <a href="{{ route('import.preview', [$token, 'mode' => $value, 'show' => $show]) }}"
                       class="ui-pill {{ $meta['mode'] === $value ? 'ui-pill-active' : '' }}"
                       @if ($meta['mode'] === $value) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <dl class="grid grid-cols-3 sm:grid-cols-6 divide-x divide-y sm:divide-y-0 divide-slate-divider">
            <div class="ui-stat"><dt class="ui-stat-label">Baris data</dt><dd class="ui-stat-value">{{ $fmt($counts['total']) }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Baru</dt><dd class="ui-stat-value">{{ $fmt($counts['create']) }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Diperbarui</dt><dd class="ui-stat-value">{{ $fmt($counts['update']) }}</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Dilewati</dt><dd class="ui-stat-value">{{ $fmt($counts['skip']) }}</dd><dd class="ui-stat-sub">sudah ada di database</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Perlu dicek</dt><dd class="ui-stat-value {{ $counts['warning'] ? 'text-telat-amber' : '' }}">{{ $fmt($counts['warning']) }}</dd><dd class="ui-stat-sub">tetap diimpor</dd></div>
            <div class="ui-stat"><dt class="ui-stat-label">Gagal</dt><dd class="ui-stat-value {{ $counts['error'] ? 'text-belum-red' : '' }}">{{ $fmt($counts['error']) }}</dd><dd class="ui-stat-sub">tidak diimpor</dd></div>
        </dl>
    </section>

    @if ($header['problem'] !== null)
        <div class="ui-note ui-note-belum" role="alert"><p>{{ $header['problem'] }}</p></div>
    @elseif ($blocked)
        <div class="ui-note ui-note-belum" role="alert">
            <p>Kolom wajib tidak ditemukan di file: <span class="mono font-semibold">{{ implode(', ', $header['missing']) }}</span>. Pastikan baris pertama file berisi header seperti di sheet {{ $target->sheetName() }}, atau pilih jenis data yang sesuai.</p>
        </div>
    @endif

    <details class="ui-card group" @if ($blocked || $header['ignored']) open @endif>
        <summary class="ui-card-head list-none [&::-webkit-details-marker]:hidden">
            <div>
                <h2 class="ui-card-title">Pencocokan kolom</h2>
                <p class="ui-card-sub">
                    {{ count($header['index']) }} kolom cocok
                    @if ($header['ignored']), {{ count($header['ignored']) }} kolom di file diabaikan @endif
                </p>
            </div>
            <span class="ui-btn pointer-events-none"><span class="group-open:hidden">Tampilkan</span><span class="hidden group-open:inline">Sembunyikan</span></span>
        </summary>
        <div class="ui-table-wrap !max-h-[360px]">
            <table class="ui-table">
                <thead><tr><th>Kolom</th><th>Header di file</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($header['columns'] as $item)
                        <tr>
                            <td><span class="mono text-ink">{{ $item['column']->name }}</span></td>
                            <td>{!! $item['header'] !== null ? '<span class="mono">'.e($item['header']).'</span>' : '-' !!}</td>
                            <td>
                                @if ($item['header'] !== null)
                                    <span class="ui-badge ui-badge-hadir">Cocok</span>
                                @elseif ($item['column']->required)
                                    <span class="ui-badge ui-badge-belum">Wajib, tidak ada</span>
                                @else
                                    <span class="ui-badge">Tidak ada, dikosongkan</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    @foreach ($header['ignored'] as $ignored)
                        <tr>
                            <td class="text-slate-muted">-</td>
                            <td><span class="mono">{{ $ignored }}</span></td>
                            <td><span class="ui-badge ui-badge-telat">Diabaikan</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>

    @unless ($blocked)
        <section class="ui-card" aria-labelledby="rowsTitle">
            <div class="ui-card-head flex-wrap">
                <div>
                    <h2 id="rowsTitle" class="ui-card-title">Isi file</h2>
                    <p class="ui-card-sub">Nomor baris sama dengan nomor baris di spreadsheet</p>
                </div>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Saring baris">
                    @foreach (['all' => ['Semua', $counts['total']], 'error' => ['Gagal', $counts['error']], 'warning' => ['Perlu dicek', $counts['warning']]] as $value => [$label, $n])
                        <a href="{{ route('import.preview', [$token, 'show' => $value]) }}"
                           class="ui-pill {{ $show === $value ? 'ui-pill-active' : '' }}"
                           @if ($show === $value) aria-current="true" @endif>{{ $label }} <span class="ui-pill-count">{{ $fmt($n) }}</span></a>
                    @endforeach
                </div>
            </div>

            @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
                <p class="ui-card-body text-[11.5px] text-slate-muted">
                    {{ match ($show) { 'error' => 'Tidak ada baris yang gagal.', 'warning' => 'Tidak ada baris yang perlu dicek.', default => 'File ini tidak berisi baris data di bawah header.' } }}
                </p>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th data-filter="baris" class="num">Baris</th>
                                <th data-filter="hasil">Hasil</th>
                                <th data-filter="keterangan">Keterangan</th>
                                @foreach ($target->previewColumns() as $i => $column)<th data-filter="c{{ $i }}">{{ str_replace('_', ' ', $column) }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @include('partials.filter-empty', ['rows' => $rows, 'colspan' => 3 + count($target->previewColumns())])
                            @foreach ($rows as $row)
                                <tr>
                                    <td class="num text-slate-muted">{{ $row['line'] }}</td>
                                    <td><span class="ui-badge {{ $actionBadge[$row['action']][0] }}">{{ $actionBadge[$row['action']][1] }}</span></td>
                                    <td class="min-w-[220px] max-w-[360px]">
                                        @foreach ($row['errors'] as $message)
                                            <p class="text-belum-red">{{ $message }}</p>
                                        @endforeach
                                        @foreach ($row['warnings'] as $message)
                                            <p class="text-telat-amber">{{ $message }}</p>
                                        @endforeach
                                        @if (! $row['errors'] && ! $row['warnings'])<span class="text-slate-muted" aria-label="Tidak ada catatan">-</span>@endif
                                    </td>
                                    @foreach ($row['cells'] as $column => $value)
                                        <td class="max-w-[220px] truncate {{ str_starts_with($column, 'ID_') || $column === 'Username' ? 'mono' : '' }}" title="{{ $value }}">{{ $value !== '' ? $value : '-' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $rows->links() }}
                @if ($rows->total() >= $limit)
                    <p class="px-3 py-2 border-t border-slate-divider text-[10.5px] text-slate-muted">Menampilkan {{ $fmt($limit) }} baris pertama. Hitungan di atas mencakup seluruh file.</p>
                @endif
            @endif
        </section>
    @endunless

    <div class="ui-card ui-card-body flex flex-col sm:flex-row sm:items-center gap-3 md:sticky md:bottom-3 z-10">
        <p class="flex-1 text-[11.5px] text-slate-body">
            @if ($blocked)
                File ini belum bisa diimpor.
            @elseif ($rejected)
                <span class="font-semibold text-belum-red">{{ $fmt($counts['error']) }} baris gagal, jadi tidak ada yang bisa diimpor.</span> Perbaiki semua baris gagal lalu unggah ulang.
            @elseif ($importable === 0)
                Tidak ada baris yang akan disimpan dengan mode ini.
            @else
                {{ $fmt($counts['create']) }} baris baru dan {{ $fmt($counts['update']) }} baris diperbarui akan disimpan sekaligus.
                @if ($counts['error']) {{ $fmt($counts['error']) }} baris gagal dilewati. @endif
            @endif
        </p>
        <div class="flex flex-col-reverse sm:flex-row gap-2">
            <form method="POST" action="{{ route('import.cancel', $token) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="ui-btn ui-btn-touch w-full">{{ $blocked ? 'Unggah file lain' : 'Batal' }}</button>
            </form>
            @unless ($blocked)
                <form method="POST" action="{{ route('import.commit', $token) }}" data-lock-submit>
                    @csrf
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch w-full" data-busy-label="Mengimpor..." @disabled($importable === 0 || $rejected)>
                        Impor {{ $fmt($importable) }} baris
                    </button>
                </form>
            @endunless
        </div>
    </div>
</x-layouts.app>
