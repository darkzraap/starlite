{{-- Daftar kunjungan ODP hari ini. Selama belum clock-out sales bisa kirim evidence, menghapus, dan menambah ODP. --}}
@php
    $active = $record->odpActive();
    $done = $record->odpDone();
    $removedPlan = $record->odpPlan()->reject(fn ($v) => $v->isActive());
    $editable = ! $record->jam_out;
    $hasVisits = $record->odpVisits->isNotEmpty();
    // Alasan tidak berkunjung tersimpan: hari ini dianggap tanpa kunjungan ODP, jadi tambah ODP dan evidence ditutup.
    $canVisit = $editable && blank($record->odp_skip_reason);
@endphp
<section id="odpVisits" class="ui-card scroll-mt-16" aria-labelledby="odpVisitTitle">
    <div class="ui-card-head">
        <div class="min-w-0">
            <h2 id="odpVisitTitle" class="ui-card-title">Kunjungan ODP</h2>
            <p class="ui-card-sub">
                @if ($active->isEmpty())
                    Tidak ada ODP di daftar kunjungan
                @else
                    <span class="tabular-nums">{{ $done->count() }} dari {{ $active->count() }}</span> ODP sudah ada evidence · plan {{ $record->odpPlan()->count() }} ODP
                @endif
            </p>
        </div>
        @if ($canVisit)
            <button type="button" class="ui-btn ui-btn-touch shrink-0" data-dialog-open="odpAddDialog">Tambah ODP</button>
        @endif
    </div>

    @if ($editable && $blocked)
        <p class="border-b border-slate-divider px-3 py-2 text-[11px] text-slate-muted">
            @unless ($hasVisits)
                Titik ODP di stasiun bertugasmu sekarang sudah tersedia. Tekan Tambah ODP untuk memilihnya.
            @endunless
            Datangi ODP lalu tekan Kirim evidence: foto di lokasi ODP dan posisimu maksimal {{ $radius }} m dari titiknya. Clock-out terbuka setelah minimal 1 ODP punya evidence, atau setelah kamu mengisi alasan tidak mengunjungi ODP.
        </p>
    @endif

    @if ($active->isEmpty())
        <p class="ui-card-body text-[11.5px] text-slate-muted">
            {{ $removedPlan->isNotEmpty() ? 'Semua ODP plan sudah dihapus dari daftar kunjungan.' : 'Hari ini tidak ada rencana kunjungan ODP.' }}
        </p>
    @else
        <ul class="divide-y divide-slate-divider">
            @foreach ($active as $visit)
                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2.5">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-1.5">
                            <span class="mono text-[12px] font-bold text-ink">{{ $visit->kode }}</span>
                            <span class="ui-badge {{ $visit->planned ? 'ui-badge-sky' : '' }}">{{ $visit->planned ? 'Plan' : 'Tambahan' }}</span>
                        </p>
                        <p class="mt-0.5 text-[11px] text-slate-muted">
                            {{ $visit->stasiun ?: '-' }}
                            @if ($visit->hasEvidence())
                                · {{ $visit->manual ? 'dicatat Admin' : 'evidence '.$visit->evidence_at->timezone(\App\Support\Timezone::forProvinsi($record->provinsi)['tz'])->format('H:i').', jarak '.$visit->jarak_m.' m' }}
                            @endif
                        </p>
                    </div>
                    @if ($visit->foto)
                        <a href="{{ route('attendance.odp-photo', $visit) }}" target="_blank" rel="noopener" class="ui-thumb" data-photo="{{ route('attendance.odp-photo', $visit) }}" data-photo-title="Evidence {{ $visit->kode }}">
                            <img src="{{ route('attendance.odp-photo', $visit) }}" alt="" width="36" height="36" loading="lazy"><span>Foto</span>
                        </a>
                    @endif
                    <span class="ui-badge {{ $visit->hasEvidence() ? 'ui-badge-hadir' : 'ui-badge-belum' }}">{{ $visit->hasEvidence() ? 'Evidence terkirim' : 'Belum ada evidence' }}</span>
                    @if ($canVisit)
                        <div class="flex w-full gap-1.5 sm:w-auto">
                            <button type="button" class="ui-btn ui-btn-touch flex-1 {{ $visit->hasEvidence() ? '' : 'ui-btn-primary' }}" data-dialog-open="odpEvidenceDialog"
                                    data-evidence-action="{{ route('clock.odp.evidence', $visit) }}" data-evidence-kode="{{ $visit->kode }}"
                                    data-evidence-lat="{{ $visit->odp?->latitude ?? $visit->odp_lat }}" data-evidence-lng="{{ $visit->odp?->longitude ?? $visit->odp_lng }}">
                                {{ $visit->hasEvidence() ? 'Kirim ulang' : 'Kirim evidence' }}
                            </button>
                            <button type="button" class="ui-btn ui-btn-danger ui-btn-touch" data-keep-scroll
                                    data-confirm-action="{{ route('clock.odp.destroy', $visit) }}"
                                    data-confirm-title="Hapus {{ $visit->kode }} dari kunjungan?"
                                    data-confirm="{{ $visit->planned ? 'ODP ini tetap tercatat sebagai plan, tetapi tidak dihitung sebagai kunjungan aktual.' : 'ODP tambahan ini dihapus dari daftar kunjungan.' }}{{ $visit->foto ? ' Foto evidence-nya ikut terhapus.' : '' }}"
                                    data-confirm-ok="Hapus">Hapus</button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($removedPlan->isNotEmpty())
        <p class="border-t border-slate-divider px-3 py-2 text-[11px] text-slate-muted">
            Plan yang dihapus: <span class="mono">{{ $removedPlan->pluck('kode')->implode(', ') }}</span>
        </p>
    @endif

    {{-- Pilihan tidak ada kunjungan aktual: alasan menggantikan evidence sebagai syarat clock-out. --}}
    @if ($record->odp_skip_reason)
        <div class="flex flex-wrap items-start gap-2 border-t border-slate-divider px-3 py-2.5">
            <div class="min-w-0 flex-1 text-[11.5px]">
                <p class="font-semibold text-telat-amber">Tidak ada kunjungan ODP</p>
                <p class="text-slate-body">{{ $record->odp_skip_reason }}</p>
                @if ($editable)
                    <p class="mt-1 text-[11px] text-slate-muted">Tambah ODP dan kirim evidence ditutup karena hari ini dinyatakan tanpa kunjungan ODP. Hapus alasan ini untuk membukanya lagi.</p>
                @endif
            </div>
            @if ($editable)
                <button type="button" class="ui-btn ui-btn-touch" data-dialog-open="odpSkipDialog">Ubah alasan</button>
                <button type="button" class="ui-btn ui-btn-danger ui-btn-touch" data-keep-scroll data-confirm-action="{{ route('clock.odp.unskip') }}"
                        data-confirm-title="Hapus alasan tidak berkunjung?" data-confirm="Setelah dihapus, kamu bisa menambah ODP dan mengirim evidence lagi, dan clock-out kembali menunggu evidence minimal 1 ODP." data-confirm-ok="Hapus alasan">Hapus</button>
            @endif
        </div>
    @elseif ($editable && ($hasVisits || $blocked) && $done->isEmpty())
        <div class="flex flex-wrap items-center gap-2 border-t border-slate-divider px-3 py-2.5">
            <p class="min-w-0 flex-1 text-[11.5px] text-slate-muted">Tidak bisa mengunjungi ODP hari ini?</p>
            <button type="button" class="ui-btn ui-btn-touch" data-dialog-open="odpSkipDialog">Tidak ada kunjungan ODP</button>
        </div>
    @endif
</section>

@if ($editable)
    {{-- Pop up: alasan tidak mengunjungi ODP --}}
    <dialog id="odpSkipDialog" class="ui-sheet" aria-labelledby="odpSkipTitle" @if (old('_form') === 'odp-skip') data-auto-open @endif>
        <form method="POST" action="{{ route('clock.odp.skip') }}" data-lock-submit data-keep-scroll novalidate>
            @csrf
            <input type="hidden" name="_form" value="odp-skip">
            <div class="ui-sheet-head">
                <div>
                    <h2 id="odpSkipTitle" class="ui-card-title">Tidak ada kunjungan ODP</h2>
                    <p class="ui-card-sub">Alasan ini tercatat di riwayat absensi dan terlihat oleh PIC dan Admin</p>
                </div>
                <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
            </div>
            <div class="ui-card-body space-y-3">
                <div>
                    <label for="odpSkipReason" class="ui-label">Alasan tidak mengunjungi ODP</label>
                    <textarea id="odpSkipReason" name="alasan" rows="4" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Contoh: hujan deras dan akses ke lokasi ODP tertutup banjir" required @error('alasan') aria-invalid="true" @enderror>{{ old('alasan', $record->odp_skip_reason) }}</textarea>
                    @include('partials.field-error', ['name' => 'alasan'])
                    <p class="ui-help">Minimal 10 karakter. Setelah disimpan, clock-out bisa diproses tanpa evidence ODP, tetapi ODP tidak bisa ditambah dan evidence tidak bisa dikirim lagi.</p>
                </div>
                <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Menyimpan...">Simpan alasan</button>
            </div>
        </form>
    </dialog>

    {{-- Pop up: tambah ODP ke daftar kunjungan --}}
    <dialog id="odpAddDialog" class="ui-sheet" aria-labelledby="odpAddTitle">
        <form method="POST" action="{{ route('clock.odp.store') }}" data-lock-submit data-keep-scroll novalidate>
            @csrf
            <div class="ui-sheet-head">
                <div>
                    <h2 id="odpAddTitle" class="ui-card-title">Tambah ODP</h2>
                    <p class="ui-card-sub">ODP di stasiun bertugas hari ini</p>
                </div>
                <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
            </div>
            <div class="ui-card-body space-y-3">
                @include('clock.partials.odp-picker', [
                    'pickerId' => 'odpAdd',
                    'legend' => 'Pilih ODP yang akan dikunjungi',
                    'stations' => app(\App\Services\OdpVisitService::class)->stationsOf($record),
                    'exclude' => $active->pluck('kode')->all(),
                ])
                <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Menambahkan..." data-odp-submit disabled>Tambah ke daftar kunjungan</button>
            </div>
        </form>
    </dialog>

    {{-- Pop up: kirim evidence. Satu form untuk semua ODP, tujuan diganti sesuai tombol yang ditekan. --}}
    <dialog id="odpEvidenceDialog" class="ui-sheet" aria-labelledby="odpEvidenceTitle">
        <form method="POST" action="" enctype="multipart/form-data" data-clock-form data-odp-evidence-form data-fresh-location data-radius="{{ $radius }}" data-lock-submit data-keep-scroll novalidate>
            @csrf
            <div class="ui-sheet-head">
                <div class="min-w-0">
                    <h2 id="odpEvidenceTitle" class="ui-card-title">Evidence <span class="mono" data-evidence-title></span></h2>
                    <p class="ui-card-sub">Foto di lokasi ODP, posisimu maksimal {{ $radius }} m dari titiknya</p>
                </div>
                <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
            </div>
            <div class="ui-card-body space-y-3">
                @include('clock.partials.capture', ['photoLabel' => 'Foto di lokasi ODP', 'camera' => 'environment'])
                <p role="status" data-evidence-distance hidden></p>
                <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Mengirim evidence..." data-requires-capture disabled>Kirim evidence</button>
            </div>
        </form>
    </dialog>
@endif
