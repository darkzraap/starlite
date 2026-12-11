@php
    $hm = fn ($t) => $t ? substr($t, 0, 5) : '--:--';
    $isLate = $today && strcasecmp((string) $today->status_in, 'Late') === 0;
    // overdue: belum clock-in hari ini, tetapi absensi sebelumnya belum clock-out.
    $stage = $today ? (! $today->jam_out ? 'out' : 'done') : ($overdue ? 'overdue' : 'in');
    $outOpen = $now->format('H:i') >= $minClockOut;
    $userStations = collect(explode(',', (string) $user->stasiun))->map(fn ($s) => trim($s))->filter();
    $izinPending = $izinRequests->where('status', 'Pending')->count();
    $openForm = old('_form');
@endphp
<x-layouts.app title="{{ $user->name }}" breadcrumb="Menu Utama">
    <div class="space-y-3">
        {{-- Jam lokal dan aturan jam kerja --}}
        <section class="ui-card" aria-labelledby="profilTitle">
            <div class="ui-card-head">
                <div class="min-w-0">
                    <h2 id="profilTitle" class="ui-card-title truncate">{{ $user->stasiun ?: 'Stasiun belum diisi' }}</h2>
                    <p class="ui-card-sub truncate">{{ $user->provinsi ?: 'Provinsi belum diisi' }} · {{ $now->translatedFormat('l, d M Y') }}</p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="ui-stat-label">Jam {{ $zone['label'] }}</p>
                    <p class="font-mono text-[15px] font-bold tabular-nums text-ink" data-live-clock data-tz="{{ $zone['tz'] }}">{{ $now->format('H:i:s') }}</p>
                </div>
            </div>
            <dl class="grid grid-cols-2 divide-x divide-slate-divider">
                <div class="ui-stat"><dt class="ui-stat-label">Batas clock-in</dt><dd class="font-mono text-[13px] font-bold tabular-nums text-ink">{{ $maxClockIn }} {{ $zone['label'] }}</dd></div>
                <div class="ui-stat"><dt class="ui-stat-label">Minimal clock-out</dt><dd class="font-mono text-[13px] font-bold tabular-nums text-ink">{{ $minClockOut }} {{ $zone['label'] }}</dd></div>
            </dl>
        </section>

        <button type="button" class="ui-btn ui-btn-touch w-full" data-refresh-page>
            <i class="fa-solid fa-rotate" aria-hidden="true"></i> Refresh page
        </button>

        @include('clock.partials.app-setup')

        {{-- Tombol aksi: form terbuka sebagai pop up --}}
        <div class="grid grid-cols-2 gap-3">
            @if ($stage === 'in')
                <button type="button" class="ui-action ui-action-in" data-dialog-open="clockInDialog">
                    <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                    <span class="ui-action-label">Clock-In</span>
                    <span class="ui-action-sub">Batas {{ $maxClockIn }} {{ $zone['label'] }}</span>
                </button>
            @elseif ($stage === 'overdue')
                <button type="button" class="ui-action ui-action-in" data-dialog-open="lateOutDialog">
                    <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                    <span class="ui-action-label">Clock-In</span>
                    <span class="ui-action-sub">Clock-out {{ $overdue->tanggal->translatedFormat('j M') }} belum selesai</span>
                </button>
            @elseif ($stage === 'out')
                <button type="button" class="ui-action ui-action-out" data-dialog-open="clockOutDialog">
                    <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                    <span class="ui-action-label">Clock-Out</span>
                    <span class="ui-action-sub">{{ $odpBlocked ? 'Catat rumah atau isi alasan dulu' : ($outOpen ? 'Sudah bisa dikirim' : 'Dibuka '.$minClockOut.' '.$zone['label']) }}</span>
                </button>
            @else
                <div class="ui-action ui-action-done" role="status">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span class="ui-action-label">Presensi lengkap</span>
                    <span class="ui-action-sub">Clock-out {{ $hm($today->jam_out) }} {{ $zone['label'] }}</span>
                </div>
            @endif
            <button type="button" class="ui-action ui-action-izin" data-dialog-open="izinDialog">
                <i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i>
                <span class="ui-action-label">Ajukan Izin</span>
                <span class="ui-action-sub">{{ $izinPending ? $izinPending.' menunggu PIC' : ($hasPic ? 'Ke PIC '.$user->pic : 'PIC belum ada') }}</span>
            </button>
        </div>

        {{-- Syarat rumah untuk clock-out: dua jalan keluar ditaruh tepat di bawah tombol aksi. --}}
        @if ($stage === 'out' && $odpBlocked)
            <div class="ui-note ui-note-belum flex-col items-stretch" role="status">
                <p>Clock-out terkunci. Catat minimal 1 rumah, atau kirim alasan kalau hari ini tidak ada rumah yang dikunjungi.</p>
                <div class="grid grid-cols-2 gap-2">
                    <a href="#odpVisits" class="ui-btn ui-btn-primary h-auto! min-h-11 px-2! py-1.5 text-center text-[12px]! leading-tight whitespace-normal">Catat rumah</a>
                    <button type="button" class="ui-btn h-auto! min-h-11 px-2! py-1.5 text-center text-[12px]! leading-tight whitespace-normal" data-dialog-open="odpSkipDialog">Tidak ada rumah</button>
                </div>
            </div>
        @endif

        @include('clock.partials.reminders')

        {{-- Pekerjaan hari ini ditaruh paling atas: kirim evidence ODP lalu catat rumah. --}}
        @if ($today)
            @include('clock.partials.odp-visits', ['record' => $today, 'blocked' => $odpBlocked])
        @endif
        @if ($stage === 'out')
            @include('clock.partials.tracker', ['record' => $today, 'track' => $track])
        @endif

        {{-- Status hari ini --}}
        <section class="ui-card" aria-labelledby="hariIniTitle">
            <div class="ui-card-head"><h2 id="hariIniTitle" class="ui-card-title">Presensi hari ini</h2></div>
            <dl class="grid grid-cols-2 divide-x divide-slate-divider">
                <div class="ui-stat gap-1">
                    <dt class="ui-stat-label">Clock-in</dt>
                    <dd class="ui-stat-value font-mono">{{ $hm($today?->jam_in) }}</dd>
                    <dd>
                        @if (! $today)
                            <span class="ui-badge ui-badge-belum">Belum clock-in</span>
                        @elseif ($isLate)
                            <span class="ui-badge ui-badge-telat">Terlambat</span>
                        @else
                            <span class="ui-badge ui-badge-hadir">Tepat waktu</span>
                        @endif
                    </dd>
                </div>
                <div class="ui-stat gap-1">
                    <dt class="ui-stat-label">Clock-out</dt>
                    <dd class="ui-stat-value font-mono">{{ $hm($today?->jam_out) }}</dd>
                    <dd>
                        @if ($today?->jam_out)
                            <span class="ui-badge ui-badge-hadir">Lengkap</span>
                        @elseif ($today)
                            <span class="ui-badge ui-badge-belum">Belum clock-out</span>
                        @else
                            <span class="ui-badge">Menunggu clock-in</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        {{-- Total HC per bulan --}}
        <section id="totalHc" class="ui-card" aria-labelledby="totalHcTitle">
            <form method="GET" action="{{ route('clock.show') }}#totalHc" class="ui-card-head flex-wrap">
                <h2 id="totalHcTitle" class="ui-card-title">Total HC</h2>
                <div class="flex items-center gap-1.5">
                    <label for="bulan" class="sr-only">Bulan</label>
                    <select id="bulan" name="bulan" class="ui-input w-auto!">
                        @foreach ($months as $m)
                            <option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $m)->translatedFormat('F Y') }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="ui-btn ui-btn-touch">Tampilkan</button>
                </div>
            </form>
            <div class="ui-stat">
                <p class="ui-stat-label">HC didapat</p>
                <p class="ui-stat-value">{{ number_format($monthHc, 0, ',', '.') }}</p>
                <p class="ui-stat-sub">{{ $monthDays ? 'dari '.$monthDays.' hari absen' : 'belum ada absen di bulan ini' }}</p>
            </div>
        </section>

        @if ($today)
            @include('clock.partials.plan', ['record' => $today])
        @endif

        {{-- Pengajuan izin saya --}}
        <section class="ui-card" aria-labelledby="riwayatIzinTitle">
            <div class="ui-card-head"><h2 id="riwayatIzinTitle" class="ui-card-title">Pengajuan izin saya</h2></div>
            @if ($izinRequests->isEmpty())
                <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada pengajuan izin.</p>
            @else
                <ul class="divide-y divide-slate-divider">
                    @foreach ($izinRequests as $r)
                        <li class="space-y-1 px-3 py-2.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                @include('partials.leave-status', ['status' => $r->status])
                                <span class="ui-badge ui-badge-izin">{{ $r->jenis }}</span>
                                <span class="text-[11.5px] font-semibold tabular-nums text-ink">{{ $r->jumlah_hari }} hari</span>
                                @if ($r->status === 'Pending')
                                    <button type="button" class="ui-btn ui-btn-danger ui-btn-touch ml-auto" data-confirm="Pengajuan izin {{ $r->jumlah_hari }} hari ini akan dibatalkan." data-confirm-title="Batalkan pengajuan?" data-confirm-ok="Batalkan" data-confirm-action="{{ route('izin.cancel', $r) }}">Batalkan</button>
                                @endif
                            </div>
                            <p class="text-[11.5px] tabular-nums text-slate-body">{{ implode(', ', array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d)->translatedFormat('d M'), $r->tanggal_izin ?? [])) }}</p>
                            <p class="text-[11.5px] text-slate-muted">{{ $r->keterangan }}</p>
                            @if ($r->diproses_oleh)
                                <p class="text-[10.5px] text-slate-muted">{{ $r->diproses_oleh }}{{ $r->catatan ? ': '.$r->catatan : '' }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Riwayat absen --}}
        <section class="ui-card" aria-labelledby="riwayatTitle">
            <div class="ui-card-head"><h2 id="riwayatTitle" class="ui-card-title">Riwayat 31 hari terakhir</h2></div>
            @if ($history->isEmpty())
                <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada riwayat absen.</p>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table ui-table-grouped" data-no-filter>
                        <thead>
                            <tr>
                                <th rowspan="2">Tanggal</th><th rowspan="2" class="num">Clock-in</th><th rowspan="2">Status</th><th rowspan="2" class="num">Clock-out</th>
                                <th colspan="5" scope="colgroup" class="ui-th-group ui-th-plan">Plan</th>
                                <th colspan="6" scope="colgroup" class="ui-th-group ui-th-aktual">Aktual</th>
                            </tr>
                            <tr>
                                <th class="ui-th-plan">Stasiun</th><th class="ui-th-plan">Rencana wilayah</th><th class="ui-th-plan">ODP</th><th class="num ui-th-plan">Target visit</th><th class="num ui-th-plan">Target HC</th>
                                <th class="ui-th-aktual">Stasiun</th><th class="ui-th-aktual">ODP</th><th class="num ui-th-aktual">Rumah</th><th class="num ui-th-aktual">WO</th><th class="num ui-th-aktual">HC</th><th class="num ui-th-aktual">Ditolak</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($history as $a)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('D, d M') }}</td>
                                    <td class="num">{{ $a->jam_in ? substr($a->jam_in, 0, 5) : '-' }}</td>
                                    <td>@include('partials.attendance-status', ['a' => $a])</td>
                                    <td class="num">@include('partials.jam-out', ['a' => $a])</td>
                                    <td class="min-w-[130px]">{{ $a->stasiun_in ?: $a->stasiun ?: '-' }}</td>
                                    <td class="min-w-[150px]">{{ $a->visit_kemana_in ?: '-' }}</td>
                                    <td class="min-w-[120px]">@include('attendance._odp-list', ['visits' => $a->odpPlan(), 'photos' => false])</td>
                                    <td class="num">{{ $a->target_visit ?? '-' }}</td>
                                    <td class="num">{{ $a->target_closing_hc ?? '-' }}</td>
                                    <td class="min-w-[130px]">{{ $a->stasiun_out ?: '-' }}@if ($a->visit_kemana_out)<span class="block text-[10.5px] text-slate-muted">{{ $a->visit_kemana_out }}</span>@endif</td>
                                    <td class="min-w-[120px]">@include('attendance._odp-list', ['visits' => $a->odpDone(), 'photos' => false])@if ($a->odp_skip_reason)<span class="block text-[10.5px] font-semibold text-telat-amber" title="{{ $a->odp_skip_reason }}">Tanpa rumah</span>@endif @include('attendance._odp-detail', ['a' => $a])</td>
                                    <td class="num">{{ $a->odpHouses()->count() ?: '-' }}</td>
                                    <td class="num">{{ $a->aktual_wo ?? '-' }}</td>
                                    <td class="num">{{ $a->aktual_hc ?? '-' }}</td>
                                    <td class="num">{{ $a->aktual_ditolak ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    {{-- Pop up: Clock-in --}}
    @if ($stage === 'in')
        <dialog id="clockInDialog" class="ui-sheet" aria-labelledby="clockInTitle" @if ($openForm === 'in') data-auto-open @endif>
            <form method="POST" action="{{ route('clock.in') }}" enctype="multipart/form-data" data-clock-form data-lock-submit novalidate>
                @csrf
                <input type="hidden" name="_form" value="in">
                <div class="ui-sheet-head">
                    <div>
                        <h2 id="clockInTitle" class="ui-card-title">Clock-in</h2>
                        <p class="ui-card-sub">Isi rencana hari ini, ambil foto selfie, lalu kirim</p>
                    </div>
                    <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
                </div>
                <div class="ui-card-body space-y-3">
                    @include('clock.partials.stations', ['name' => 'stasiun_in', 'legend' => 'Stasiun bertugas', 'checked' => old('stasiun_in', $userStations->all())])
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="target_visit" class="ui-label">Target kunjungan</label>
                            <input id="target_visit" name="target_visit" type="number" inputmode="numeric" min="0" class="ui-input tabular-nums" value="{{ old('target_visit') }}" required @error('target_visit') aria-invalid="true" @enderror>
                            @include('partials.field-error', ['name' => 'target_visit'])
                        </div>
                        <div>
                            <label for="target_closing_hc" class="ui-label">Target closing HC</label>
                            <input id="target_closing_hc" name="target_closing_hc" type="number" inputmode="numeric" min="0" class="ui-input tabular-nums" value="{{ old('target_closing_hc') }}" @error('target_closing_hc') aria-invalid="true" @enderror>
                            @include('partials.field-error', ['name' => 'target_closing_hc'])
                        </div>
                    </div>
                    <div>
                        <label for="visit_kemana_in" class="ui-label">Rencana wilayah kunjungan</label>
                        <input id="visit_kemana_in" name="visit_kemana_in" class="ui-input" value="{{ old('visit_kemana_in') }}" placeholder="Contoh: Rangkah, Ploso, Tambak Sari" required @error('visit_kemana_in') aria-invalid="true" @enderror>
                        @include('partials.field-error', ['name' => 'visit_kemana_in'])
                    </div>
                    @include('clock.partials.odp-picker', ['pickerId' => 'odpPlan', 'legend' => 'Rencana kunjungan ODP', 'stationsFrom' => 'stasiun_in[]', 'selected' => old('odp_ids', []), 'required' => true])
                    @include('clock.partials.capture')
                    <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Mengirim clock-in..." data-requires-capture disabled>
                        <i class="fa-solid fa-camera" aria-hidden="true"></i> Clock-in sekarang
                    </button>
                </div>
            </form>
        </dialog>
    @endif

    {{-- Pop up: clock-out susulan. Dibuka dari tombol Clock-In selama absensi sebelumnya belum clock-out. --}}
    @if ($stage === 'overdue')
        <dialog id="lateOutDialog" class="ui-sheet" aria-labelledby="lateOutTitle" @if ($openForm === 'late-out') data-auto-open @endif>
            <form method="POST" action="{{ route('clock.out-late') }}" enctype="multipart/form-data" data-clock-form data-lock-submit novalidate>
                @csrf
                <input type="hidden" name="_form" value="late-out">
                <div class="ui-sheet-head">
                    <div class="min-w-0">
                        <h2 id="lateOutTitle" class="ui-card-title">Selesaikan clock-out {{ $overdueLabel }}</h2>
                        <p class="ui-card-sub">Clock-in hari ini terbuka setelah clock-out ini terkirim</p>
                    </div>
                    <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
                </div>
                <div class="ui-card-body space-y-3">
                    <div class="ui-note ui-note-belum" role="alert">
                        <p>Kamu harus menyelesaikan clock-out {{ $overdue->tanggal->translatedFormat('l, j F Y') }} dulu (clock-in pukul {{ $hm($overdue->jam_in) }}). Jam clock-out tercatat saat dikirim dan ditandai susulan.</p>
                    </div>
                    @include('clock.partials.summary', ['record' => $overdue, 'summaryId' => 'lateOutSummary', 'title' => 'Hasil '.$overdue->tanggal->translatedFormat('l, j M')])
                    @if ($overdueNeedsOdpReason)
                        <div>
                            <label for="alasan_odp" class="ui-label">Alasan tidak ada rumah</label>
                            <textarea id="alasan_odp" name="alasan_odp" rows="3" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Contoh: hujan deras dan akses ke lokasi ODP tertutup banjir" required @error('alasan_odp') aria-invalid="true" @enderror>{{ old('alasan_odp') }}</textarea>
                            @include('partials.field-error', ['name' => 'alasan_odp'])
                            <p class="ui-help">Tanggal itu belum ada rumah tercatat. Minimal 10 karakter.</p>
                        </div>
                    @endif
                    <div>
                        <label for="alasan_susulan" class="ui-label">Alasan tidak clock-out {{ $overdueLabel }}</label>
                        <textarea id="alasan_susulan" name="alasan_susulan" rows="3" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Contoh: baterai HP habis saat masih di lapangan" required @error('alasan_susulan') aria-invalid="true" @enderror>{{ old('alasan_susulan') }}</textarea>
                        @include('partials.field-error', ['name' => 'alasan_susulan'])
                        <p class="ui-help">Minimal 10 karakter. Alasan ini terlihat oleh PIC dan Admin.</p>
                    </div>
                    @include('clock.partials.capture')
                    <button type="submit" class="ui-btn ui-btn-dark h-12! w-full text-[13px]!" data-busy-label="Mengirim clock-out..." data-requires-capture disabled>
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Kirim clock-out susulan
                    </button>
                </div>
            </form>
        </dialog>
    @endif

    {{-- Pop up: Clock-out --}}
    @if ($stage === 'out')
        <dialog id="clockOutDialog" class="ui-sheet" aria-labelledby="clockOutTitle" @if ($openForm === 'out') data-auto-open @endif>
            <form method="POST" action="{{ route('clock.out') }}" enctype="multipart/form-data" data-clock-form data-lock-submit novalidate @if ($odpBlocked) data-blocked @endif>
                @csrf
                <input type="hidden" name="_form" value="out">
                <div class="ui-sheet-head">
                    <div>
                        <h2 id="clockOutTitle" class="ui-card-title">Clock-out</h2>
                        <p class="ui-card-sub">Cek hasil hari ini, ambil foto selfie, lalu kirim</p>
                    </div>
                    <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
                </div>
                <div class="ui-card-body space-y-3">
                    @if ($odpBlocked)
                        <div class="ui-note ui-note-belum flex-col items-stretch" role="alert">
                            <p>Clock-out terkunci. Catat minimal 1 rumah lewat kartu Kunjungan ODP, atau kirim alasan kalau hari ini tidak ada rumah yang dikunjungi.</p>
                            <button type="button" class="ui-btn h-auto! min-h-11 w-full py-1.5 text-center text-[12px]! leading-tight whitespace-normal" data-dialog-open="odpSkipDialog">Kirim alasan tidak ada rumah</button>
                        </div>
                    @endif
                    @unless ($outOpen)
                        <div class="ui-note ui-note-telat" role="status">
                            <p>Clock-out dibuka mulai pukul <span class="font-semibold tabular-nums">{{ $minClockOut }} {{ $zone['label'] }}</span>. Formulir bisa diisi dulu, tombol kirim aktif setelah jam itu.</p>
                        </div>
                    @endunless
                    @include('clock.partials.summary', ['record' => $today, 'summaryId' => 'clockOutSummary', 'title' => 'Hasil hari ini'])
                    <p class="ui-help mt-0!">Dihitung dari data rumah di kartu Kunjungan ODP. Kalau ada rumah yang belum dicatat, tambahkan dulu sebelum clock-out.</p>
                    @include('clock.partials.capture')
                    <button type="submit" class="ui-btn ui-btn-dark h-12! w-full text-[13px]!" data-busy-label="Mengirim clock-out..." data-requires-capture
                            @unless ($outOpen) data-opens-at="{{ $minClockOut }}" @endunless disabled>
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Clock-out sekarang
                    </button>
                </div>
            </form>
        </dialog>
    @endif

    {{-- Pop up: Ajukan izin --}}
    <dialog id="izinDialog" class="ui-sheet" aria-labelledby="izinTitle" @if ($openForm === 'izin') data-auto-open @endif>
        <div class="ui-sheet-head">
            <div>
                <h2 id="izinTitle" class="ui-card-title">Ajukan izin</h2>
                <p class="ui-card-sub">Dikirim ke PIC {{ $hasPic ? $user->pic : '(belum ditetapkan)' }}</p>
            </div>
            <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
        </div>
        @if (! $hasPic)
            <div class="ui-card-body"><div class="ui-note ui-note-telat"><p>Kamu belum memiliki PIC. Hubungi Admin untuk menetapkan PIC sebelum mengajukan izin.</p></div></div>
        @else
            <form method="POST" action="{{ route('izin.store') }}" class="ui-card-body space-y-3" data-lock-submit novalidate>
                @csrf
                <input type="hidden" name="_form" value="izin">
                <div>
                    <label for="jenis" class="ui-label">Jenis izin</label>
                    <select id="jenis" name="jenis" class="ui-input" required>
                        @foreach (\App\Models\LeaveRequest::JENIS as $j)
                            <option value="{{ $j }}" @selected(old('jenis', 'Izin Pribadi') === $j)>{{ $j }}</option>
                        @endforeach
                    </select>
                    @include('partials.field-error', ['name' => 'jenis'])
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="dari" class="ui-label">Tanggal mulai</label>
                        <input id="dari" name="dari" type="date" min="{{ $izinMin }}" max="{{ $izinMax }}" value="{{ old('dari', $izinToday->toDateString()) }}" class="ui-input tabular-nums" required @error('dari') aria-invalid="true" @enderror>
                        @include('partials.field-error', ['name' => 'dari'])
                    </div>
                    <div>
                        <label for="sampai" class="ui-label">Tanggal selesai</label>
                        <input id="sampai" name="sampai" type="date" min="{{ $izinMin }}" max="{{ $izinMax }}" value="{{ old('sampai') }}" class="ui-input tabular-nums" @error('sampai') aria-invalid="true" @enderror>
                        @include('partials.field-error', ['name' => 'sampai'])
                    </div>
                </div>
                <p class="ui-help mt-0!">Tanggal selesai dikosongkan jika hanya satu hari.</p>
                <div>
                    <label for="keterangan" class="ui-label">Keterangan</label>
                    <textarea id="keterangan" name="keterangan" rows="3" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Alasan izin, minimal 5 karakter" required @error('keterangan') aria-invalid="true" @enderror>{{ old('keterangan') }}</textarea>
                    @include('partials.field-error', ['name' => 'keterangan'])
                </div>
                <p class="ui-help mt-0!">Tanggal yang diterima: {{ \Carbon\CarbonImmutable::parse($izinMin)->translatedFormat('d M Y') }} sampai {{ \Carbon\CarbonImmutable::parse($izinMax)->translatedFormat('d M Y') }}, maksimal {{ \App\Services\LeaveService::MAX_DAYS }} hari per pengajuan.</p>
                <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Mengirim...">Kirim pengajuan</button>
            </form>
        @endif
    </dialog>

    @include('attendance._photo-dialog')
</x-layouts.app>
