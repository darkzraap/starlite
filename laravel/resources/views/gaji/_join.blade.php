{{-- Tanggal masuk satu sales: sumber, jenis (full/tengah bulan), dan form ubah. --}}
<div class="whitespace-nowrap">
    @if ($r['join_date'])
        <span class="mono font-semibold text-ink">{{ \Carbon\CarbonImmutable::parse($r['join_date'])->translatedFormat('d M Y') }}</span>
        <span class="ui-badge {{ $r['join_source'] === 'akun' ? 'ui-badge-hadir' : 'ui-badge-telat' }}" title="{{ $r['join_source'] === 'akun' ? 'Dari data akun' : 'Tanggal masuk di akun belum diisi, sementara memakai clock-in pertama' }}">{{ $r['join_source'] === 'akun' ? 'akun' : 'sementara' }}</span>
        <span class="block text-[10px] text-slate-muted">{{ $r['belum_bergabung'] ? 'Belum bergabung bulan ini' : ($r['is_full'] ? 'Full 1 bulan' : 'Masuk tengah bulan') }}</span>
    @else
        <span class="text-slate-muted">Belum diisi</span>
        <span class="block text-[10px] text-slate-muted">Dianggap full bulan</span>
    @endif
</div>
<details class="mt-0.5">
    <summary class="cursor-pointer text-[10.5px] font-semibold text-sky-action-deep hover:text-sky-action">Ubah</summary>
    <form method="POST" action="{{ route('gaji.join', $u) }}" class="mt-1 flex items-center gap-1">
        @csrf @method('PUT')
        <label for="join-{{ $u->id }}" class="sr-only">Tanggal masuk {{ $u->name }}</label>
        <input id="join-{{ $u->id }}" name="tanggal_masuk" type="date" value="{{ $u->tanggal_masuk?->toDateString() }}" class="ui-input !w-32 tabular-nums">
        <button type="submit" class="ui-btn ui-btn-primary">Simpan</button>
    </form>
    <p class="ui-help">Kosongkan lalu simpan untuk menghapus.</p>
</details>
