@php $fmt = fn ($n) => number_format($n, 0, ',', '.'); @endphp
<x-layouts.app title="Pengajuan Izin" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="izinTitle">
        <form method="GET" class="ui-card-head flex-wrap" role="search">
            <h2 id="izinTitle" class="sr-only">Daftar pengajuan izin</h2>
            <div class="-mx-1 flex max-w-full gap-1.5 overflow-x-auto px-1">
                <a href="{{ route('izin.index', array_filter(['q' => $search])) }}" class="ui-pill {{ $status ? '' : 'ui-pill-active' }}">Semua <span class="ui-pill-count">{{ $fmt($total) }}</span></a>
                @foreach (\App\Http\Controllers\LeaveManagementController::FILTERS as $key => $label)
                    <a href="{{ route('izin.index', array_filter(['q' => $search, 'status' => $key])) }}" class="ui-pill {{ $status === $key ? 'ui-pill-active' : '' }}">{{ $label }} <span class="ui-pill-count">{{ $fmt($counts[$key] ?? 0) }}</span></a>
                @endforeach
            </div>
            <div class="flex w-full items-center gap-1.5 sm:w-auto">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <label for="q" class="sr-only">Cari</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="ui-input sm:w-60" placeholder="Cari nama, PIC, jenis, keterangan">
                <button type="submit" class="ui-btn ui-btn-touch">Cari</button>
            </div>
        </form>

        @if ($rows->isEmpty() && ! \App\Support\ColumnFilter::active())
            <p class="ui-card-body text-[11.5px] text-slate-muted">{{ $search !== '' || $status ? 'Tidak ada pengajuan yang cocok dengan filter ini.' : 'Belum ada pengajuan izin.' }}</p>
        @else
            <div class="ui-table-wrap max-md:hidden">
                <table class="ui-table">
                    <thead>
                        <tr><th data-filter="sales">Sales</th><th data-filter="pic">PIC</th><th data-filter="jenis">Jenis</th><th data-filter="tanggal">Tanggal</th><th data-filter="hari" class="num">Hari</th><th data-filter="keterangan">Keterangan</th><th data-filter="status">Status</th>@if ($canApprove)<th><span class="sr-only">Aksi</span></th>@endif</tr>
                    </thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $rows, 'colspan' => $canApprove ? 8 : 7])
                        @foreach ($rows as $l)
                            <tr>
                                <td class="whitespace-nowrap">
                                    <span class="block font-semibold text-ink">{{ $l->nama_sales }}</span>
                                    <span class="mono text-slate-muted">{{ $l->username }}</span>
                                </td>
                                <td class="whitespace-nowrap">{{ $l->pic ?: '-' }}</td>
                                <td class="whitespace-nowrap"><span class="ui-badge ui-badge-izin">{{ $l->jenis }}</span></td>
                                <td class="min-w-[130px] tabular-nums">{{ implode(', ', array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d)->translatedFormat('d M'), $l->tanggal_izin ?? [])) }}</td>
                                <td class="num">{{ $l->jumlah_hari }}</td>
                                <td class="min-w-[180px]">
                                    {{ $l->keterangan }}
                                    @if ($l->diproses_oleh)<span class="block text-[10.5px] text-slate-muted">{{ $l->diproses_oleh }}{{ $l->catatan ? ': '.$l->catatan : '' }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap">@include('partials.leave-status', ['status' => $l->status])</td>
                                @if ($canApprove)
                                    <td class="min-w-[230px]">@include('izin._actions', ['suffix' => 't'])</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{-- Layar kecil: kartu per pengajuan supaya tombol keputusan langsung terlihat tanpa geser --}}
            <ul class="divide-y divide-slate-divider md:hidden">
                @foreach ($rows as $l)
                    <li class="space-y-1.5 px-3 py-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-[12px] font-semibold text-ink">{{ $l->nama_sales }}</p>
                                <p class="truncate text-[10.5px] text-slate-muted"><span class="mono">{{ $l->username }}</span> · PIC {{ $l->pic ?: '-' }}</p>
                            </div>
                            @include('partials.leave-status', ['status' => $l->status])
                        </div>
                        <p class="flex flex-wrap items-center gap-1.5 text-[11.5px] tabular-nums text-slate-body">
                            <span class="ui-badge ui-badge-izin">{{ $l->jenis }}</span>
                            <span class="font-semibold text-ink">{{ $l->jumlah_hari }} hari</span>
                            {{ implode(', ', array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d)->translatedFormat('d M'), $l->tanggal_izin ?? [])) }}
                        </p>
                        <p class="text-[11.5px] text-slate-body">{{ $l->keterangan }}</p>
                        @if ($l->diproses_oleh)<p class="text-[10.5px] text-slate-muted">{{ $l->diproses_oleh }}{{ $l->catatan ? ': '.$l->catatan : '' }}</p>@endif
                        @if ($canApprove)<div class="pt-0.5">@include('izin._actions', ['suffix' => 'c'])</div>@endif
                    </li>
                @endforeach
            </ul>
            {{ $rows->links() }}
        @endif
    </section>
</x-layouts.app>
