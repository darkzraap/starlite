@php
    $hm = fn ($t) => $t ? substr($t, 0, 5) : '--:--';
    $isLate = $today && strcasecmp((string) $today->status_in, 'Late') === 0;
    $stage = ! $today ? 'in' : (! $today->jam_out ? 'out' : 'done');
    $outOpen = $now->format('H:i') >= $minClockOut;
    $userStations = collect(explode(',', (string) $user->stasiun))->map(fn ($s) => trim($s))->filter();
@endphp
<x-layouts.app title="Absen" breadcrumb="Menu Utama">
    <div class="mx-auto w-full max-w-xl space-y-3">
        {{-- Identitas, jam lokal, dan aturan jam kerja --}}
        <section class="ui-card" aria-labelledby="profilTitle">
            <div class="ui-card-head">
                <div class="min-w-0">
                    <h2 id="profilTitle" class="ui-card-title truncate">{{ $user->name }}</h2>
                    <p class="ui-card-sub truncate">{{ $user->stasiun ?: 'Stasiun belum diisi' }} · {{ $user->provinsi ?: 'Provinsi belum diisi' }}</p>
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

        {{-- Status hari ini --}}
        <section class="ui-card" aria-labelledby="hariIniTitle">
            <div class="ui-card-head">
                <h2 id="hariIniTitle" class="ui-card-title">Presensi hari ini</h2>
                <span class="text-[11px] font-semibold tabular-nums text-slate-muted">{{ $now->translatedFormat('l, d M Y') }}</span>
            </div>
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

        @if ($stage === 'in')
            <form method="POST" action="{{ route('clock.in') }}" enctype="multipart/form-data" class="ui-card" data-clock-form data-lock-submit novalidate>
                @csrf
                <div class="ui-card-head">
                    <div>
                        <h2 class="ui-card-title">Clock-in</h2>
                        <p class="ui-card-sub">Isi rencana hari ini, ambil foto selfie, lalu kirim</p>
                    </div>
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
                    @include('clock.partials.capture')
                    <button type="submit" class="ui-btn ui-btn-primary h-12! w-full text-[13px]!" data-busy-label="Mengirim clock-in..." data-requires-capture disabled>
                        <i class="fa-solid fa-camera" aria-hidden="true"></i> Clock-in sekarang
                    </button>
                </div>
            </form>
        @elseif ($stage === 'out')
            @include('clock.partials.plan', ['record' => $today])
            @include('clock.partials.tracker', ['record' => $today, 'track' => $track])

            <form method="POST" action="{{ route('clock.out') }}" enctype="multipart/form-data" class="ui-card" data-clock-form data-lock-submit novalidate>
                @csrf
                <div class="ui-card-head">
                    <div>
                        <h2 class="ui-card-title">Clock-out</h2>
                        <p class="ui-card-sub">Isi capaian hari ini, ambil foto selfie, lalu kirim</p>
                    </div>
                </div>
                <div class="ui-card-body space-y-3">
                    @unless ($outOpen)
                        <div class="ui-note ui-note-telat" role="status">
                            <p>Clock-out dibuka mulai pukul <span class="font-semibold tabular-nums">{{ $minClockOut }} {{ $zone['label'] }}</span>. Formulir bisa diisi dulu, tombol kirim aktif setelah jam itu.</p>
                        </div>
                    @endunless
                    @include('clock.partials.stations', ['name' => 'stasiun_out', 'legend' => 'Stasiun yang dikunjungi', 'checked' => old('stasiun_out', collect(explode(',', (string) $today->stasiun_in))->map(fn ($s) => trim($s))->filter()->all())])
                    <div>
                        <label for="visit_kemana_out" class="ui-label">Realisasi wilayah kunjungan</label>
                        <input id="visit_kemana_out" name="visit_kemana_out" class="ui-input" value="{{ old('visit_kemana_out', $today->visit_kemana_in) }}" required @error('visit_kemana_out') aria-invalid="true" @enderror>
                        @include('partials.field-error', ['name' => 'visit_kemana_out'])
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['aktual_wo' => 'Realisasi WO', 'aktual_hc' => 'Realisasi HC', 'pending_wo' => 'Pending WO'] as $field => $label)
                            <div>
                                <label for="{{ $field }}" class="ui-label">{{ $label }}</label>
                                <input id="{{ $field }}" name="{{ $field }}" type="number" inputmode="numeric" min="0" class="ui-input text-center tabular-nums" value="{{ old($field) }}" required
                                       @if ($field === 'aktual_wo') data-cid-count @endif @error($field) aria-invalid="true" @enderror>
                                @include('partials.field-error', ['name' => $field])
                            </div>
                        @endforeach
                    </div>
                    <fieldset>
                        <legend class="ui-label">Nomor Customer ID</legend>
                        <p class="ui-help mt-0! mb-1.5" data-cid-empty>Kolom muncul sesuai angka Realisasi WO.</p>
                        <div class="grid grid-cols-2 gap-2" data-cid-list data-old='@json(old('cid', []))'></div>
                        @include('partials.field-error', ['name' => 'cid'])
                    </fieldset>
                    @include('clock.partials.capture')
                    <button type="submit" class="ui-btn ui-btn-dark h-12! w-full text-[13px]!" data-busy-label="Mengirim clock-out..." data-requires-capture
                            @unless ($outOpen) data-opens-at="{{ $minClockOut }}" @endunless disabled>
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Clock-out sekarang
                    </button>
                </div>
            </form>
        @else
            @include('clock.partials.plan', ['record' => $today])
        @endif

        {{-- Riwayat --}}
        <section class="ui-card" aria-labelledby="riwayatTitle">
            <div class="ui-card-head">
                <h2 id="riwayatTitle" class="ui-card-title">Riwayat 31 hari terakhir</h2>
            </div>
            @if ($history->isEmpty())
                <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada riwayat absen.</p>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead><tr><th>Tanggal</th><th class="num">Masuk</th><th>Status</th><th class="num">Pulang</th><th class="num">WO</th><th class="num">HC</th></tr></thead>
                        <tbody>
                            @foreach ($history as $a)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('D, d M') }}</td>
                                    <td class="num">{{ $a->jam_in ? substr($a->jam_in, 0, 5) : '-' }}</td>
                                    <td>@include('partials.attendance-status', ['a' => $a])</td>
                                    <td class="num">{{ $a->jam_out ? substr($a->jam_out, 0, 5) : '-' }}</td>
                                    <td class="num">{{ $a->aktual_wo ?? '-' }}</td>
                                    <td class="num">{{ $a->aktual_hc ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>
