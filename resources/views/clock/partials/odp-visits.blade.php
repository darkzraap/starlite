{{-- Daftar kunjungan ODP hari ini. Selama belum clock-out sales bisa kirim evidence, menghapus, menambah ODP, dan mencatat rumah di sekitar ODP. --}}
@php
    $active = $record->odpActive();
    $done = $record->odpDone();
    $removedPlan = $record->odpPlan()->reject(fn ($v) => $v->isActive());
    $editable = ! $record->jam_out;
    $hasVisits = $record->odpVisits->isNotEmpty();
    // Alasan tidak berkunjung tersimpan: hari ini dianggap tanpa kunjungan ODP, jadi tambah ODP dan evidence ditutup.
    $canVisit = $editable && blank($record->odp_skip_reason);
    $houseTotal = $active->sum(fn ($v) => $v->houses->count());
    // Satu petunjuk langkah berikutnya, supaya sales tidak perlu membaca seluruh kartu.
    $step = match (true) {
        ! $canVisit || $active->isEmpty() => null,
        $done->isEmpty() => 'evidence',
        $houseTotal === 0 => 'rumah',
        default => 'lanjut',
    };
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

    @if ($editable && $blocked && ! $hasVisits)
        <div class="border-b border-slate-divider p-3">
            <div class="ui-note"><p>Titik ODP di stasiun bertugasmu sekarang sudah tersedia. Tekan <strong>Tambah ODP</strong> untuk memilihnya, lalu kirim evidence.</p></div>
        </div>
    @elseif ($step)
        <div class="border-b border-slate-divider p-3">
            <div class="ui-note" role="status">
                <p>
                    @if ($step === 'evidence')
                        <strong>Langkah 1.</strong> Datangi ODP, lalu tekan <strong>Kirim evidence</strong>. Foto di lokasi ODP, posisimu maksimal {{ $radius }} m dari titiknya.
                    @elseif ($step === 'rumah')
                        <strong>Langkah 2.</strong> Setiap selesai mendatangi satu rumah, tekan <strong>Tambah Rumah</strong> di ODP-nya lalu pilih hasilnya.
                    @else
                        <strong class="tabular-nums">{{ $houseTotal }} rumah tercatat.</strong> Tambah rumah lagi bila masih ada{{ isset($minClockOut) ? ', atau clock-out mulai pukul '.$minClockOut.' '.($zone['label'] ?? '') : '' }}.
                    @endif
                </p>
            </div>
        </div>
    @endif

    @if ($active->isEmpty())
        <p class="ui-card-body text-[11.5px] text-slate-muted">
            {{ $removedPlan->isNotEmpty() ? 'Semua ODP plan sudah dihapus dari daftar kunjungan.' : 'Hari ini tidak ada rencana kunjungan ODP.' }}
        </p>
    @else
        {{-- Satu blok bergaris per ODP: judul, info, angka rumah, aksi, lalu tabel rumah. --}}
        <ul class="divide-y divide-slate-edge">
            @foreach ($active as $visit)
                @php
                    $evidenceAttrs = [
                        'data-dialog-open' => 'odpEvidenceDialog',
                        'data-evidence-action' => route('clock.odp.evidence', $visit),
                        'data-evidence-kode' => $visit->kode,
                        'data-evidence-lat' => $visit->odp?->latitude ?? $visit->odp_lat,
                        'data-evidence-lng' => $visit->odp?->longitude ?? $visit->odp_lng,
                    ];
                    $attrs = collect($evidenceAttrs)->map(fn ($value, $key) => $key.'="'.e($value).'"')->implode(' ');
                @endphp
                <li class="[&>*:last-child]:border-b-0">
                    <div class="flex items-center gap-1.5 border-b border-slate-divider bg-page-ground px-3 py-2">
                        <span class="mono min-w-0 truncate text-[12.5px] font-bold text-ink">{{ $visit->kode }}</span>
                        <span class="ui-badge shrink-0 {{ $visit->planned ? 'ui-badge-sky' : '' }}">{{ $visit->planned ? 'Plan' : 'Tambahan' }}</span>
                        <span class="ui-badge ml-auto shrink-0 {{ $visit->hasEvidence() ? 'ui-badge-hadir' : 'ui-badge-belum' }}">{{ $visit->hasEvidence() ? 'Evidence terkirim' : 'Belum ada evidence' }}</span>
                    </div>
                    <dl class="grid {{ $visit->foto ? 'grid-cols-[minmax(0,1fr)_68px_64px_52px]' : 'grid-cols-[minmax(0,1fr)_68px_64px]' }} divide-x divide-slate-divider border-b border-slate-divider">
                        <div class="min-w-0 px-3 py-1.5">
                            <dt class="ui-stat-label">Stasiun</dt>
                            <dd class="truncate text-[11.5px] text-slate-body" title="{{ $visit->stasiun }}">{{ $visit->stasiun ?: '-' }}</dd>
                        </div>
                        <div class="px-2 py-1.5">
                            <dt class="ui-stat-label">Evidence</dt>
                            <dd class="font-mono text-[11.5px] font-semibold tabular-nums text-ink">
                                @if ($visit->hasEvidence())
                                    {{ $visit->manual ? 'Admin' : $visit->evidence_at->timezone(\App\Support\Timezone::forProvinsi($record->provinsi)['tz'])->format('H:i') }}
                                @else
                                    <span class="text-slate-faint">-</span>
                                @endif
                            </dd>
                        </div>
                        <div class="px-2 py-1.5">
                            <dt class="ui-stat-label">Jarak</dt>
                            <dd class="text-[11.5px] font-semibold tabular-nums text-ink">{!! $visit->hasEvidence() && ! $visit->manual ? e($visit->jarak_m).' m' : '<span class="text-slate-faint">-</span>' !!}</dd>
                        </div>
                        @if ($visit->foto)
                            <div class="flex items-center justify-center">
                                <dt class="sr-only">Foto</dt>
                                <dd>
                                    <a href="{{ route('attendance.odp-photo', $visit) }}" target="_blank" rel="noopener" class="ui-thumb mr-0!" data-photo="{{ route('attendance.odp-photo', $visit) }}" data-photo-title="Evidence {{ $visit->kode }}">
                                        <img src="{{ route('attendance.odp-photo', $visit) }}" alt="Foto evidence {{ $visit->kode }}" width="36" height="36" loading="lazy">
                                    </a>
                                </dd>
                            </div>
                        @endif
                    </dl>
                    {{-- Sebelum evidence: satu aksi utama, Kirim evidence. --}}
                    @if ($canVisit && ! $visit->hasEvidence())
                        <div class="flex gap-1.5 border-b border-slate-divider p-3">
                            <button type="button" class="ui-btn ui-btn-primary h-11! flex-1 text-[13px]!" {!! $attrs !!}>Kirim evidence</button>
                            <button type="button" class="ui-btn ui-btn-danger h-11!" data-keep-scroll
                                    data-confirm-action="{{ route('clock.odp.destroy', $visit) }}"
                                    data-confirm-title="Hapus {{ $visit->kode }} dari kunjungan?"
                                    data-confirm="{{ $visit->planned ? 'ODP ini tetap tercatat sebagai plan, tetapi tidak dihitung sebagai kunjungan aktual.' : 'ODP tambahan ini dihapus dari daftar kunjungan.' }}{{ $visit->foto ? ' Foto evidence-nya ikut terhapus.' : '' }}"
                                    data-confirm-ok="Hapus">Hapus</button>
                        </div>
                    @endif
                    @include('clock.partials.odp-houses', ['visit' => $visit, 'canVisit' => $canVisit])
                    {{-- Sesudah evidence: Kirim ulang dan hapus ODP dibuat kecil di baris paling bawah. --}}
                    @if ($canVisit && $visit->hasEvidence())
                        <div class="flex items-center gap-1.5 border-b border-slate-divider px-3 py-2">
                            <p class="min-w-0 flex-1 text-[11px] text-slate-muted">Foto evidence perlu diganti?</p>
                            <button type="button" class="ui-btn ui-btn-touch" {!! $attrs !!}>Kirim ulang</button>
                            @if ($visit->houses->isEmpty())
                                <button type="button" class="ui-btn ui-btn-danger ui-btn-touch" data-keep-scroll
                                        data-confirm-action="{{ route('clock.odp.destroy', $visit) }}"
                                        data-confirm-title="Hapus {{ $visit->kode }} dari kunjungan?"
                                        data-confirm="{{ $visit->planned ? 'ODP ini tetap tercatat sebagai plan, tetapi tidak dihitung sebagai kunjungan aktual.' : 'ODP tambahan ini dihapus dari daftar kunjungan.' }}{{ $visit->foto ? ' Foto evidence-nya ikut terhapus.' : '' }}"
                                        data-confirm-ok="Hapus">Hapus</button>
                            @endif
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

    {{-- Pop up: hasil kunjungan satu rumah. Satu form untuk tambah dan ubah rumah di semua ODP, isinya diganti oleh odp-house.js. --}}
    <dialog id="odpHouseDialog" class="ui-sheet" aria-labelledby="odpHouseTitle">
        <form method="POST" action="" data-house-form data-lock-submit data-keep-scroll>
            @csrf
            <input type="hidden" name="_method" value="PATCH" disabled data-house-method>
            <div class="ui-sheet-head">
                <div class="min-w-0">
                    <h2 id="odpHouseTitle" class="ui-card-title" data-house-title>Rumah</h2>
                    <p class="ui-card-sub">Pilih hasilnya, lalu simpan</p>
                </div>
                <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
            </div>
            <div class="ui-card-body space-y-3">
                {{-- Lokasi dibaca otomatis saat menambah rumah dan ikut tersimpan. Saat mengubah, titiknya tetap. --}}
                <div class="flex items-center gap-2 rounded-md border border-slate-edge px-3 py-2 text-[11.5px]" data-house-geo-box aria-live="polite">
                    <input type="hidden" name="lat" disabled data-house-lat>
                    <input type="hidden" name="lng" disabled data-house-lng>
                    <input type="hidden" name="akurasi" disabled data-house-acc>
                    <i class="fa-solid fa-location-dot text-slate-muted" aria-hidden="true"></i>
                    <p class="min-w-0 flex-1 font-semibold text-slate-body" data-house-geo>Membaca lokasimu...</p>
                    <button type="button" class="ui-btn ui-btn-touch shrink-0" data-house-geo-retry hidden>Coba lagi</button>
                </div>
                <fieldset>
                    <legend class="ui-label">Hasil</legend>
                    <div class="grid grid-cols-3 gap-1.5">
                        @foreach (\App\Models\OdpHouse::HASIL as $hasil)
                            <label class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-md border border-slate-edge text-[13px] font-semibold text-slate-body has-checked:border-sky-action has-checked:bg-sky-wash has-checked:text-sky-action-deep">
                                <input type="radio" name="hasil" value="{{ $hasil }}" class="ui-check max-md:size-5" required>
                                {{ $hasil }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset data-house-group="{{ implode('|', \App\Models\OdpHouse::WITH_CID) }}" hidden disabled>
                    <legend class="sr-only">Data pelanggan</legend>
                    <label for="houseCid" class="ui-label">CID pelanggan</label>
                    <input id="houseCid" name="cid" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9.\/_\-]*" class="ui-input font-mono uppercase placeholder:normal-case max-md:h-11 max-md:text-[14px]"
                           autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Contoh: 1234567890" required>
                    <p class="ui-help">Customer ID dari order pelanggan ini, tanpa spasi.</p>
                </fieldset>
                <fieldset data-house-group="{{ \App\Models\OdpHouse::DITOLAK }}" hidden disabled>
                    <legend class="ui-label">Jenis penolakan</legend>
                    <div class="grid gap-1.5 sm:grid-cols-2">
                        @foreach ([\App\Models\OdpHouse::TIDAK_BERMINAT => 'Tidak perlu didatangi lagi. Cukup isi alasan.', \App\Models\OdpHouse::PROSPEK => 'Masih mungkin berlangganan. Isi kontaknya.'] as $tolak => $hint)
                            <label class="flex min-h-12 cursor-pointer items-start gap-2.5 rounded-md border border-slate-edge px-3 py-2.5 has-checked:border-sky-action has-checked:bg-sky-wash">
                                <input type="radio" name="tolak" value="{{ $tolak }}" class="ui-check mt-0.5 shrink-0 max-md:size-5" required>
                                <span class="min-w-0">
                                    <span class="block text-[13px] font-semibold text-ink">{{ $tolak }}</span>
                                    <span class="block text-[11px] text-slate-muted">{{ $hint }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset data-house-group="{{ \App\Models\OdpHouse::TIDAK_BERMINAT }}" hidden disabled>
                    <legend class="sr-only">Detail tidak berminat</legend>
                    <label for="houseAlasan" class="ui-label">Alasan tidak berminat</label>
                    <textarea id="houseAlasan" name="alasan" rows="3" minlength="3" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Contoh: sudah berlangganan internet lain" required></textarea>
                </fieldset>
                <fieldset data-house-group="{{ \App\Models\OdpHouse::PROSPEK }}" class="space-y-3" hidden disabled>
                    <legend class="sr-only">Kontak prospek</legend>
                    <div>
                        <label for="houseNama" class="ui-label">Nama</label>
                        <input id="houseNama" name="nama" maxlength="100" class="ui-input max-md:h-11 max-md:text-[14px]" autocomplete="off" required>
                    </div>
                    <div>
                        <label for="houseNoHp" class="ui-label">No HP</label>
                        <input id="houseNoHp" name="no_hp" type="tel" inputmode="tel" maxlength="20" pattern="\+?[0-9][0-9 \-]{6,}[0-9]" class="ui-input font-mono max-md:h-11 max-md:text-[14px]" placeholder="0812 3456 7890" autocomplete="off" required>
                        <p class="ui-help">Angka, spasi, atau tanda hubung. Boleh diawali +62.</p>
                    </div>
                    <div>
                        <label for="houseAlamat" class="ui-label">Alamat</label>
                        <textarea id="houseAlamat" name="alamat" rows="2" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Contoh: Jl. Melati 12, RT 03/RW 05" required></textarea>
                    </div>
                    <div>
                        <label for="houseKembali" class="ui-label">Tanggal visit kembali</label>
                        <input id="houseKembali" name="tanggal_kembali" type="date" class="ui-input tabular-nums max-md:h-11 max-md:text-[14px]"
                               min="{{ $record->tanggal->toDateString() }}" max="{{ $record->tanggal->toImmutable()->addYear()->toDateString() }}" required data-house-revisit>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            @foreach ([1 => 'Besok', 3 => '3 hari lagi', 7 => '1 minggu', 14 => '2 minggu', 30 => '1 bulan'] as $days => $chip)
                                <button type="button" class="ui-chip min-h-8" data-house-revisit-days="{{ $days }}">{{ $chip }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <label for="houseCatatan" class="ui-label">Catatan tambahan</label>
                        <textarea id="houseCatatan" name="catatan" rows="2" maxlength="1000" class="ui-input h-auto py-1.5" placeholder="Contoh: minta dihubungi lagi awal bulan"></textarea>
                        <p class="ui-help">Opsional.</p>
                    </div>
                </fieldset>
                <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Menyimpan..." data-house-submit>Simpan rumah</button>
                <button type="button" class="ui-btn ui-btn-danger h-11! w-full" data-house-delete data-keep-scroll hidden
                        data-confirm="Data rumah ini dihapus dan nomor rumah setelahnya ikut bergeser." data-confirm-title="Hapus rumah ini?" data-confirm-ok="Hapus" data-confirm-action="">Hapus rumah ini</button>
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
