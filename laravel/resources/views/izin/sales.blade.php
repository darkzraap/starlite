<x-layouts.app title="Izin" breadcrumb="Menu Utama">
    <div class="mx-auto w-full max-w-3xl space-y-3">
        <section class="ui-card" aria-labelledby="ajukanTitle">
            <div class="ui-card-head">
                <div>
                    <h2 id="ajukanTitle" class="ui-card-title">Ajukan izin</h2>
                    <p class="ui-card-sub">Dikirim ke PIC {{ $hasPic ? $user->pic : '(belum ditetapkan)' }}</p>
                </div>
            </div>
            @if (! $hasPic)
                <div class="ui-card-body"><div class="ui-note ui-note-telat"><p>Kamu belum memiliki PIC. Hubungi Admin untuk menetapkan PIC sebelum mengajukan izin.</p></div></div>
            @else
                <form method="POST" action="{{ route('izin.store') }}" class="ui-card-body space-y-3" data-lock-submit novalidate>
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label for="jenis" class="ui-label">Jenis izin</label>
                            <select id="jenis" name="jenis" class="ui-input" required>
                                @foreach (\App\Models\LeaveRequest::JENIS as $j)
                                    <option value="{{ $j }}" @selected(old('jenis', 'Izin Pribadi') === $j)>{{ $j }}</option>
                                @endforeach
                            </select>
                            @include('partials.field-error', ['name' => 'jenis'])
                        </div>
                        <div>
                            <label for="dari" class="ui-label">Tanggal mulai</label>
                            <input id="dari" name="dari" type="date" min="{{ $min }}" max="{{ $max }}" value="{{ old('dari', $today->toDateString()) }}" class="ui-input tabular-nums" required @error('dari') aria-invalid="true" @enderror>
                            @include('partials.field-error', ['name' => 'dari'])
                        </div>
                        <div>
                            <label for="sampai" class="ui-label">Tanggal selesai</label>
                            <input id="sampai" name="sampai" type="date" min="{{ $min }}" max="{{ $max }}" value="{{ old('sampai') }}" class="ui-input tabular-nums" @error('sampai') aria-invalid="true" @enderror>
                            <p class="ui-help">Kosongkan jika hanya satu hari.</p>
                            @include('partials.field-error', ['name' => 'sampai'])
                        </div>
                    </div>
                    <div>
                        <label for="keterangan" class="ui-label">Keterangan</label>
                        <textarea id="keterangan" name="keterangan" rows="3" maxlength="500" class="ui-input h-auto py-1.5" placeholder="Alasan izin, minimal 5 karakter" required @error('keterangan') aria-invalid="true" @enderror>{{ old('keterangan') }}</textarea>
                        @include('partials.field-error', ['name' => 'keterangan'])
                    </div>
                    <p class="ui-help">Rentang tanggal yang diterima: {{ \Carbon\CarbonImmutable::parse($min)->translatedFormat('d M Y') }} sampai {{ \Carbon\CarbonImmutable::parse($max)->translatedFormat('d M Y') }}, maksimal {{ \App\Services\LeaveService::MAX_DAYS }} hari per pengajuan.</p>
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch w-full sm:w-auto" data-busy-label="Mengirim...">Kirim pengajuan</button>
                </form>
            @endif
        </section>

        <section class="ui-card" aria-labelledby="riwayatIzinTitle">
            <div class="ui-card-head"><h2 id="riwayatIzinTitle" class="ui-card-title">Pengajuan saya</h2></div>
            @if ($requests->isEmpty())
                <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada pengajuan izin.</p>
            @else
                <ul class="divide-y divide-slate-divider">
                    @foreach ($requests as $r)
                        <li class="px-3 py-2.5 space-y-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                @include('partials.leave-status', ['status' => $r->status])
                                <span class="ui-badge ui-badge-izin">{{ $r->jenis }}</span>
                                <span class="text-[11.5px] font-semibold tabular-nums text-ink">{{ $r->jumlah_hari }} hari</span>
                                @if ($r->status === 'Pending')
                                    <button type="button" class="ui-btn ui-btn-danger ml-auto" data-confirm="Pengajuan izin {{ $r->jumlah_hari }} hari ini akan dibatalkan." data-confirm-title="Batalkan pengajuan?" data-confirm-ok="Batalkan" data-confirm-action="{{ route('izin.cancel', $r) }}">Batalkan</button>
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
    </div>
</x-layouts.app>
