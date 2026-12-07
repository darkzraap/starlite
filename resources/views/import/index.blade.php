<x-layouts.app title="Impor Data" breadcrumb="Migrasi">
    @if ($result)
        <section class="ui-card" aria-labelledby="hasilTitle">
            <div class="ui-card-head">
                <h2 id="hasilTitle" class="ui-card-title">Impor selesai</h2>
            </div>
            <div class="ui-card-body">
                @include('import.partials.run-summary', ['run' => $result])
                @if ($result->failed_rows)
                    <p class="ui-help mt-2">Baris yang gagal tidak disimpan. Perbaiki di spreadsheet, ekspor ulang, lalu impor lagi dengan mode "{{ $modes['upsert'] }}". Baris yang sudah masuk akan diperbarui, tidak dobel.</p>
                @endif
            </div>
        </section>
    @endif

    <div class="grid gap-3 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] items-start">
        <form method="POST" action="{{ route('import.upload') }}" enctype="multipart/form-data" class="ui-card" data-lock-submit novalidate>
            @csrf
            <div class="ui-card-head">
                <div>
                    <h2 class="ui-card-title">Unggah CSV</h2>
                    <p class="ui-card-sub">Satu file untuk satu sheet. Belum ada data yang disimpan di langkah ini.</p>
                </div>
            </div>
            <div class="ui-card-body space-y-4">
                <fieldset>
                    <legend class="ui-label">Jenis data</legend>
                    <div class="border border-slate-edge rounded-md divide-y divide-slate-divider">
                        @foreach ($targets as $key => $target)
                            <label class="flex items-center gap-2.5 px-2.5 py-2 min-h-11 hover:bg-page-ground has-checked:bg-sky-wash">
                                <input type="radio" name="target" value="{{ $key }}" class="accent-sky-action" data-target-radio @checked($selected === $key)>
                                <span class="flex-1 min-w-0">
                                    <span class="block text-[12px] font-semibold text-ink">{{ $target->label() }}</span>
                                    <span class="block text-[10.5px] text-slate-muted">Sheet <span class="mono">{{ $target->sheetName() }}</span></span>
                                </span>
                                <span class="text-[10.5px] text-slate-muted tabular whitespace-nowrap">{{ number_format($existing[$key], 0, ',', '.') }} baris</span>
                            </label>
                        @endforeach
                    </div>
                    @include('partials.field-error', ['name' => 'target'])
                </fieldset>

                <div>
                    <label for="file" class="ui-label">File CSV</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" class="ui-input" required @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
                    @include('partials.field-error', ['name' => 'file'])
                    <p class="ui-help">Maksimal 20 MB. Pemisah koma, titik koma, atau tab dikenali otomatis.</p>
                </div>

                <fieldset>
                    <legend class="ui-label">Kalau datanya sudah ada di database</legend>
                    <div class="space-y-1">
                        @foreach ($modes as $value => $label)
                            <label class="flex items-center gap-2 text-[11.5px] text-slate-body min-h-8">
                                <input type="radio" name="mode" value="{{ $value }}" class="accent-sky-action" @checked(old('mode', 'upsert') === $value)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <p class="ui-help">Data dicocokkan lewat kolom ID (ID_User, ID_Absen, dan seterusnya), jadi impor ulang file yang sama tidak membuat data dobel.</p>
                </fieldset>

                <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch w-full sm:w-auto" data-busy-label="Membaca file...">Periksa file</button>
            </div>
        </form>

        <div class="space-y-3">
            @foreach ($targets as $key => $target)
                <section class="ui-card" data-target-panel="{{ $key }}" @if ($selected !== $key) hidden @endif aria-labelledby="panel-{{ $key }}">
                    <div class="ui-card-head">
                        <div class="min-w-0">
                            <h2 id="panel-{{ $key }}" class="ui-card-title">Kolom sheet {{ $target->sheetName() }}</h2>
                            <p class="ui-card-sub">{{ $target->description() }}</p>
                        </div>
                        <a href="{{ route('import.template', $key) }}" class="ui-btn shrink-0" data-no-loading>Unduh template</a>
                    </div>
                    <div class="ui-card-body space-y-2 !pb-0">
                        <div class="ui-note">
                            <p>Di Google Sheets, buka tab <span class="mono font-semibold">{{ $target->sheetName() }}</span>, lalu pilih File, Download, Comma-separated values (.csv). Hanya tab yang sedang dibuka yang ikut terunduh.</p>
                        </div>
                        @if ($target->dependencyNote())
                            <div class="ui-note ui-note-telat"><p>{{ $target->dependencyNote() }}</p></div>
                        @endif
                        <p class="text-[10.5px] text-slate-muted">Urutan kolom bebas dan huruf besar/kecil tidak berpengaruh. Kolom lain di file diabaikan.</p>
                    </div>
                    <div class="mt-2 border-t border-slate-divider">
                        @include('import.partials.columns', ['target' => $target])
                    </div>
                </section>
            @endforeach
        </div>
    </div>

    <section class="ui-card" aria-labelledby="riwayatTitle">
        <div class="ui-card-head">
            <div>
                <h2 id="riwayatTitle" class="ui-card-title">Riwayat impor</h2>
                <p class="ui-card-sub">Terbaru di atas</p>
            </div>
        </div>
        @if ($runs->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada impor.</p>
        @else
            <div class="ui-table-wrap !max-h-[420px]">
                <table class="ui-table">
                    <thead>
                        <tr><th data-filter="waktu">Waktu</th><th data-filter="data">Data</th><th data-filter="file">File</th><th data-filter="mode">Mode</th><th data-filter="total" class="num">Total</th><th data-filter="baru" class="num">Baru</th><th data-filter="diperbarui" class="num">Diperbarui</th><th data-filter="dilewati" class="num">Dilewati</th><th data-filter="gagal" class="num">Gagal</th><th data-filter="oleh">Oleh</th></tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $runs, 'colspan' => 10])
                        @foreach ($runs as $run)
                            <tr>
                                <td class="tabular whitespace-nowrap">{{ $run->created_at->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap">{{ $targetLabels[$run->target] ?? $run->target }}</td>
                                <td class="max-w-[220px] truncate"><span class="mono" title="{{ $run->filename }}">{{ $run->filename }}</span></td>
                                <td class="whitespace-nowrap">{{ $run->mode === 'upsert' ? 'Tambah dan perbarui' : 'Tambah saja' }}</td>
                                <td class="num">{{ number_format($run->total_rows, 0, ',', '.') }}</td>
                                <td class="num">{{ number_format($run->created_rows, 0, ',', '.') }}</td>
                                <td class="num">{{ number_format($run->updated_rows, 0, ',', '.') }}</td>
                                <td class="num">{{ number_format($run->skipped_rows, 0, ',', '.') }}</td>
                                <td class="num">
                                    @if ($run->failed_rows)
                                        <span class="ui-badge ui-badge-belum">{{ number_format($run->failed_rows, 0, ',', '.') }}</span>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ $run->user?->name ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $runs->links() }}
        @endif
    </section>

    <script type="module">
        // Panel kolom di kanan mengikuti jenis data yang dipilih.
        document.querySelectorAll('[data-target-radio]').forEach((radio) =>
            radio.addEventListener('change', () => {
                document.querySelectorAll('[data-target-panel]').forEach((panel) => {
                    panel.hidden = panel.dataset.targetPanel !== radio.value;
                });
            }),
        );
    </script>
</x-layouts.app>
