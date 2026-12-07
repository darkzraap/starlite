@php
    use App\Support\GajiCalculator as G;
    $u = $r['user'];
    $rp = fn ($n) => G::rupiah($n);
    $first = \Carbon\CarbonImmutable::create($year, $month, 1);
    $pct = $r['target'] > 0 ? min(100, (int) round($r['total_hc'] / $r['target'] * 100)) : 0;
    $rincian = "*RINCIAN GAJI - {$u->name}*\nPeriode: {$label}\nPIC ".($u->pic ?: '-')."\n\nTarget HC: {$r['target']}".($r['is_full'] ? ' (full bulan)' : " ({$r['hari_aktif']} hari x 2)")."\nRealisasi HC: {$r['total_hc']}\nStatus: ".($r['capai'] ? 'capai target' : 'tidak capai')."\n\n"
        .($r['capai']
            ? "- {$r['hc_dasar']} HC x 66.667 = ".$rp($r['gaji_dasar'])."\n".($r['tier'] ? "- Tier {$r['tier']}: {$r['hc_lebih']} HC x ".number_format($r['fee_tier'], 0, ',', '.').' = '.$rp($r['gaji_tier'])."\n" : '')
            : "- {$r['total_hc']} HC x 50.000 = ".$rp($r['gaji_dasar'])."\n")
        ."\n*TOTAL GAJI: ".$rp($r['total']).'*'.($r['reward'] ? "\nTambahan reward barang senilai ".$rp($r['reward']) : '');
@endphp
<section class="ui-card" aria-labelledby="detailTitle">
    <div class="ui-card-head flex-wrap">
        <div>
            <h2 id="detailTitle" class="ui-card-title">{{ $u->name }} <span class="mono font-medium text-slate-muted">{{ $u->username }}</span></h2>
            <p class="ui-card-sub">PIC {{ $u->pic ?: '-' }} · {{ $u->stasiun ?: '-' }} · {{ $label }}</p>
        </div>
        <div class="flex items-center gap-1.5">
            <span class="text-right"><span class="ui-stat-label block">Total gaji</span><span class="text-[15px] font-bold tabular-nums text-hadir-green">{{ $rp($r['total']) }}</span></span>
            <button type="button" class="ui-btn ui-btn-touch" data-copy="{{ $rincian }}">Salin rincian</button>
            <a href="{{ route('gaji.index', ['bulan' => $month, 'tahun' => $year]) }}" class="ui-btn ui-btn-touch">Kembali</a>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-3 p-3 lg:grid-cols-5">
        {{-- Kalender --}}
        <div class="lg:col-span-3">
            <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-semibold uppercase text-slate-muted" aria-hidden="true">
                @foreach (['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'] as $d)<span>{{ $d }}</span>@endforeach
            </div>
            <div class="mt-1 grid grid-cols-7 gap-1">
                @for ($i = 0; $i < $first->dayOfWeek; $i++)<div></div>@endfor
                @php $cum = 0; $targetMarked = false; $tierMarked = []; @endphp
                @for ($d = 1; $d <= $r['days_in_month']; $d++)
                    @php
                        $iso = $first->day($d)->toDateString();
                        $day = $r['daily'][$iso] ?? null;
                        $izin = $izinByDate[$iso] ?? null;
                        $cls = 'bg-page-ground border-slate-edge text-slate-faint';
                        $body = '';
                        if ($day) {
                            $cum += $day['hc'];
                            if ($day['hc'] > 0) { $cls = 'bg-hadir-wash border-hadir-edge text-hadir-green'; $body = '+'.$day['hc'].' HC'; }
                            else { $cls = 'bg-sky-wash border-sky-edge text-sky-action-deep'; $body = $day['jam_out'] ? '0 HC' : 'Belum out'; }
                        } elseif ($r['join_date'] && $iso < $r['join_date']) { $body = 'Belum gabung'; }
                        elseif ($izin) { $cls = 'bg-izin-wash border-izin-edge text-izin-violet'; $body = $izin === 'Approved' ? 'Izin' : 'Izin menunggu'; }
                        elseif ($iso > $today) { $body = ''; }
                        else { $cls = 'bg-belum-wash border-belum-edge text-belum-red'; $body = 'Tidak hadir'; }

                        $marks = [];
                        if ($day && ! $targetMarked && $r['target'] > 0 && $cum >= $r['target']) { $marks[] = 'TGT'; $targetMarked = true; }
                        foreach (G::TIERS as $t) {
                            if ($day && empty($tierMarked[$t['tier']]) && $cum >= $t['min']) { $marks[] = 'T'.$t['tier']; $tierMarked[$t['tier']] = true; }
                        }
                    @endphp
                    <div class="flex min-h-[58px] flex-col justify-between rounded-md border p-1 {{ $cls }} {{ $iso === $today ? 'ring-2 ring-sky-action/40' : '' }}">
                        <div class="flex items-center justify-between gap-0.5">
                            <span class="text-[11px] font-semibold tabular-nums">{{ $d }}</span>
                            <span class="flex gap-0.5">@foreach ($marks as $m)<span class="rounded-sm bg-ink px-1 text-[8.5px] font-bold text-white">{{ $m }}</span>@endforeach</span>
                        </div>
                        <span class="text-center text-[10px] font-semibold leading-tight">{{ $body }}</span>
                        <span class="text-right text-[9px] tabular-nums {{ $day ? 'text-slate-muted' : 'text-transparent' }}">Σ {{ $cum }}</span>
                    </div>
                @endfor
            </div>
        </div>

        {{-- Rincian --}}
        <div class="space-y-2.5 lg:col-span-2">
            @if ($r['belum_bergabung'])
                <div class="ui-note"><p>{{ $u->name }} baru bergabung pada {{ \Carbon\CarbonImmutable::parse($r['join_date'])->translatedFormat('d M Y') }}, setelah periode ini. Tidak ada gaji.</p></div>
            @else
                <div>
                    <div class="flex justify-between text-[11px] font-semibold text-slate-body"><span>Progres target</span><span class="tabular-nums">{{ $r['total_hc'] }} / {{ $r['target'] }} HC ({{ $pct }}%)</span></div>
                    <div class="mt-1 h-2 overflow-hidden rounded-sm bg-slate-divider"><div class="h-full {{ $r['capai'] ? 'bg-hadir-green' : 'bg-belum-red' }}" style="width: {{ $pct }}%"></div></div>
                </div>
                <div class="grid grid-cols-4 gap-1 text-center">
                    @foreach ([['Dasar', '≤ 60', $r['capai'] && $r['tier'] === 0], ['Tier 1', '61-90', $r['tier'] === 1], ['Tier 2', '91-120', $r['tier'] === 2], ['Tier 3', '≥ 121', $r['tier'] === 3]] as [$name, $range, $on])
                        <div class="rounded-md border px-1 py-1 {{ $on ? 'border-ink bg-ink text-white' : 'border-slate-edge bg-page-ground text-slate-muted' }}"><span class="block text-[10px] font-bold">{{ $name }}</span><span class="block text-[9.5px] tabular-nums">{{ $range }}</span></div>
                    @endforeach
                </div>
                <ol class="divide-y divide-slate-divider text-[11.5px] text-slate-body">
                    <li class="py-2">
                        <p class="ui-stat-label">1. Target HC</p>
                        <p>
                            @if ($r['join_date']) Tanggal masuk {{ \Carbon\CarbonImmutable::parse($r['join_date'])->translatedFormat('d M Y') }} ({{ $r['join_source'] === 'akun' ? 'dari data akun' : 'sementara dari clock-in pertama' }}).
                            @else Tanggal masuk belum diisi dan belum pernah clock-in, dianggap full bulan. @endif
                            @if ($r['is_full']) Masuk dari awal bulan, target 60 HC.
                            @else {{ $r['hari_aktif'] }} hari aktif x 2 HC = {{ $r['hari_aktif'] * 2 }}{{ $r['hari_aktif'] * 2 > 60 ? ', maksimal 60' : '' }}, target {{ $r['target'] }} HC. @endif
                        </p>
                    </li>
                    <li class="py-2"><p class="ui-stat-label">2. Realisasi HC</p><p><b class="tabular-nums text-ink">{{ $r['total_hc'] }} HC</b> dari {{ $r['hari_hadir'] }} hari hadir.</p></li>
                    <li class="py-2">
                        <p class="ui-stat-label">3. Status target</p>
                        @if ($r['capai'])<p class="font-semibold text-hadir-green tabular-nums">{{ $r['total_hc'] }} ≥ {{ $r['target'] }}: capai target. Harga HC Rp 66.667 (60 HC = Rp 4.000.000).</p>
                        @else<p class="font-semibold text-belum-red tabular-nums">{{ $r['total_hc'] }} &lt; {{ $r['target'] }}: tidak capai. Semua HC Rp 50.000 tanpa tier. Kurang {{ $r['target'] - $r['total_hc'] }} HC untuk capai target.</p>@endif
                    </li>
                    <li class="py-2 tabular-nums">
                        <p class="ui-stat-label">4. Perhitungan</p>
                        <p class="flex justify-between gap-2"><span>{{ $r['hc_dasar'] }} HC x {{ $r['capai'] ? '66.667' : '50.000' }}</span><b class="text-ink">{{ $rp($r['gaji_dasar']) }}</b></p>
                        @if ($r['tier'])<p class="flex justify-between gap-2"><span>Tier {{ $r['tier'] }}: {{ $r['total_hc'] }} - 60 = {{ $r['hc_lebih'] }} HC x {{ number_format($r['fee_tier'], 0, ',', '.') }}</span><b class="text-ink">{{ $rp($r['gaji_tier']) }}</b></p>
                        @elseif ($r['capai'] && $r['total_hc'] <= 60)<p class="text-izin-violet">Butuh {{ 61 - $r['total_hc'] }} HC lagi (total 61) untuk masuk tier 1.</p>@endif
                    </li>
                </ol>
                <p class="flex items-center justify-between rounded-md bg-ink px-3 py-2 text-white"><span class="text-[10px] font-semibold uppercase tracking-wide">Total gaji</span><span class="text-[15px] font-bold tabular-nums">{{ $rp($r['total']) }}</span></p>
                @if ($r['reward'])<div class="ui-note ui-note-telat"><p>Tambahan reward barang senilai {{ $rp($r['reward']) }} (tier 3), diberikan sebagai barang, bukan uang.</p></div>@endif
            @endif
        </div>
    </div>
</section>
