@php
    // Isi ulang hanya formulir yang baru dikirim, supaya dua formulir tidak saling menimpa.
    $o = fn (string $form, string $key, $default = null) => old('type') === $form ? old($key, $default) : $default;
    $err = fn (string $bag, string $key) => $errors->getBag($bag)->first($key);
@endphp
<x-layouts.app title="Absen Manual" breadcrumb="Menu Utama">
    <div class="ui-note ui-note-telat" role="note">
        <p>Untuk sales yang terkendala HP. Data ditandai "MANUAL" beserta alasan dan nama admin, tanpa foto dan peta. Clock-out manual tidak menunggu evidence ODP.</p>
    </div>

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
        @foreach (['IN' => ['in', 'Clock-in manual'], 'OUT' => ['out', 'Clock-out manual']] as $type => [$bag, $heading])
            @php $f = $type; @endphp
            <section class="ui-card" aria-labelledby="form{{ $type }}">
                <div class="ui-card-head"><h2 id="form{{ $type }}" class="ui-card-title">{{ $heading }}</h2></div>
                <form method="POST" action="{{ route('manual.store') }}" class="ui-card-body space-y-3" data-lock-submit novalidate>
                    @csrf
                    <input type="hidden" name="type" value="{{ $type }}">
                    <div>
                        <label for="user_id_{{ $type }}" class="ui-label">Sales</label>
                        <select id="user_id_{{ $type }}" name="user_id" class="ui-input" required>
                            <option value="">Pilih sales</option>
                            @foreach ($sales as $s)<option value="{{ $s->id }}" @selected((string) $o($f, 'user_id') === (string) $s->id)>{{ $s->name }} ({{ $s->username }})</option>@endforeach
                        </select>
                        @if ($err($bag, 'user_id'))<p class="ui-error">{{ $err($bag, 'user_id') }}</p>@endif
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="tanggal_{{ $type }}" class="ui-label">Tanggal</label>
                            <input id="tanggal_{{ $type }}" name="tanggal" type="date" max="{{ $today }}" value="{{ $o($f, 'tanggal', $today) }}" class="ui-input tabular-nums" required>
                            @if ($err($bag, 'tanggal'))<p class="ui-error">{{ $err($bag, 'tanggal') }}</p>@endif
                        </div>
                        <div>
                            <label for="jam_{{ $type }}" class="ui-label">Jam</label>
                            <input id="jam_{{ $type }}" name="jam" type="time" value="{{ $o($f, 'jam') }}" class="ui-input tabular-nums" required>
                            @if ($err($bag, 'jam'))<p class="ui-error">{{ $err($bag, 'jam') }}</p>@endif
                        </div>
                    </div>
                    <div>
                        <label for="stasiun_{{ $type }}" class="ui-label">Stasiun</label>
                        <input id="stasiun_{{ $type }}" name="stasiun" value="{{ $o($f, 'stasiun') }}" class="ui-input" placeholder="Kosongkan untuk memakai stasiun akun">
                    </div>
                    <div>
                        <label for="visit_{{ $type }}" class="ui-label">{{ $type === 'IN' ? 'Rencana wilayah kunjungan' : 'Realisasi wilayah kunjungan' }}</label>
                        <input id="visit_{{ $type }}" name="visit_kemana" value="{{ $o($f, 'visit_kemana') }}" class="ui-input">
                    </div>
                    <div>
                        <label for="odp_{{ $type }}" class="ui-label">{{ $type === 'IN' ? 'Rencana kunjungan ODP' : 'ODP yang dikunjungi' }}</label>
                        <textarea id="odp_{{ $type }}" name="odp" rows="2" class="ui-input mono h-auto py-1.5" placeholder="Kode ODP, pisahkan dengan koma atau baris baru">{{ $o($f, 'odp') }}</textarea>
                        @if ($err($bag, 'odp'))<p class="ui-error">{{ $err($bag, 'odp') }}</p>@endif
                        <p class="ui-help">{{ $type === 'IN' ? 'Dicatat sebagai plan, tanpa foto.' : 'Dicatat sebagai kunjungan aktual tanpa foto dan tanpa cek jarak. Plan yang belum ber-evidence dan tidak ditulis dianggap tidak dikunjungi. Kosongkan bila daftar kunjungan tidak berubah.' }}</p>
                    </div>
                    @if ($type === 'IN')
                        <div class="grid grid-cols-2 gap-3">
                            <div><label for="tv" class="ui-label">Target kunjungan</label><input id="tv" name="target_visit" type="number" min="0" value="{{ $o($f, 'target_visit') }}" class="ui-input tabular-nums"></div>
                            <div><label for="thc" class="ui-label">Target closing HC</label><input id="thc" name="target_closing_hc" type="number" min="0" value="{{ $o($f, 'target_closing_hc') }}" class="ui-input tabular-nums"></div>
                        </div>
                    @else
                        <div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label for="awo" class="ui-label">Realisasi WO</label><input id="awo" name="aktual_wo" type="number" min="0" value="{{ $o($f, 'aktual_wo') }}" class="ui-input text-center tabular-nums"></div>
                                <div><label for="ahc" class="ui-label">Realisasi HC</label><input id="ahc" name="aktual_hc" type="number" min="0" value="{{ $o($f, 'aktual_hc') }}" class="ui-input text-center tabular-nums"></div>
                            </div>
                            <p class="ui-help">Dipakai bila sales belum mencatat rumah di Kunjungan ODP. Kalau sudah ada data rumah, WO, HC, dan ditolak diambil dari data rumah.</p>
                        </div>
                        <div>
                            <label for="alasan_odp" class="ui-label">Alasan tidak mengunjungi ODP</label>
                            <input id="alasan_odp" name="alasan_odp" maxlength="500" value="{{ $o($f, 'alasan_odp') }}" class="ui-input" placeholder="Isi bila sales tidak mengunjungi ODP sama sekali">
                            @if ($err($bag, 'alasan_odp'))<p class="ui-error">{{ $err($bag, 'alasan_odp') }}</p>@endif
                        </div>
                        <div>
                            <label for="cid" class="ui-label">Customer ID</label>
                            <textarea id="cid" name="cid" rows="2" class="ui-input h-auto py-1.5" placeholder="Pisahkan dengan koma atau baris baru">{{ $o($f, 'cid') }}</textarea>
                        </div>
                    @endif
                    <div>
                        <label for="alasan_{{ $type }}" class="ui-label">Alasan input manual</label>
                        <input id="alasan_{{ $type }}" name="alasan" maxlength="200" value="{{ $o($f, 'alasan') }}" class="ui-input" placeholder="Contoh: HP rusak, kamera tidak berfungsi" required>
                        @if ($err($bag, 'alasan'))<p class="ui-error">{{ $err($bag, 'alasan') }}</p>@endif
                    </div>
                    <button type="submit" class="ui-btn {{ $type === 'IN' ? 'ui-btn-primary' : 'ui-btn-dark' }} ui-btn-touch w-full" data-busy-label="Menyimpan...">Simpan {{ strtolower($heading) }}</button>
                </form>
            </section>
        @endforeach
    </div>

    <section class="ui-card" aria-labelledby="riwayatManual">
        <div class="ui-card-head"><h2 id="riwayatManual" class="ui-card-title">Riwayat absen manual</h2><span class="ui-card-sub">terbaru di atas</span></div>
        @if ($recent->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada absen manual.</p>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr><th data-filter="tanggal" data-filter-label="Tanggal (contoh 07/12/2026)">Tanggal</th><th data-filter="sales">Sales</th><th data-filter="masuk" class="num">Clock-in</th><th data-filter="pulang" class="num">Clock-out</th><th data-filter="keterangan">Keterangan</th></tr></thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $recent, 'colspan' => 5])
                        @foreach ($recent as $a)
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ $a->tanggal->translatedFormat('d M Y') }}</td>
                                <td class="whitespace-nowrap"><span class="block font-semibold text-ink">{{ $a->nama_sales }}</span><span class="mono text-slate-muted">{{ $a->username }}</span></td>
                                <td class="num font-mono">{{ $a->jam_in ? substr($a->jam_in, 0, 5) : '-' }}</td>
                                <td class="num font-mono">{{ $a->jam_out ? substr($a->jam_out, 0, 5) : '-' }}</td>
                                <td class="min-w-[220px] text-[11px] text-slate-body">
                                    @if (str_starts_with((string) $a->koordinat_in, 'MANUAL'))<span class="block">Clock-in: {{ $a->koordinat_in }}</span>@endif
                                    @if (str_starts_with((string) $a->koordinat_out, 'MANUAL'))<span class="block">Clock-out: {{ $a->koordinat_out }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $recent->links() }}
        @endif
    </section>
</x-layouts.app>
