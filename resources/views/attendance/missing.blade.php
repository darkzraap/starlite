<x-layouts.app title="Belum Clock-In" breadcrumb="Menu Utama">
    <section class="ui-card" aria-labelledby="belumTitle">
        <div class="ui-card-head flex-wrap">
            <div>
                <h2 id="belumTitle" class="ui-card-title">{{ $date->translatedFormat('l, d F Y') }}</h2>
                <p class="ui-card-sub">
                    {{ number_format($missing->total(), 0, ',', '.') }} dari {{ number_format($salesCount, 0, ',', '.') }} sales belum clock-in{{ $scoped ? ' (PIC '.auth()->user()->picName().')' : '' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" class="ui-btn ui-btn-touch" data-copy="{{ $waText }}">Salin ke WhatsApp</button>
                @include('attendance._date-filter')
            </div>
        </div>

        @if ($salesCount === 0)
            <p class="ui-card-body text-[11.5px] text-slate-muted">Belum ada akun sales{{ $scoped ? ' dengan PIC '.auth()->user()->picName() : '' }}.</p>
        @elseif ($missing->isEmpty() && ! \App\Support\ColumnFilter::active())
            <div class="ui-card-body"><div class="ui-note ui-note-hadir"><p>Semua sales sudah clock-in pada tanggal ini.</p></div></div>
        @else
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr><th data-filter="sales">Sales</th><th data-filter="stasiun">Stasiun</th><th data-filter="provinsi">Provinsi</th><th data-filter="pic">PIC</th><th data-filter="status">Status</th></tr></thead>
                    <tbody>
                        @include('partials.filter-empty', ['rows' => $missing, 'colspan' => 5])
                        @foreach ($missing as ['user' => $s, 'leave' => $leave])
                            <tr>
                                <td class="whitespace-nowrap">
                                    <span class="block font-semibold text-ink">{{ $s->name }}</span>
                                    <span class="mono text-slate-muted">{{ $s->username }}</span>
                                </td>
                                <td>{{ $s->stasiun ?: '-' }}</td>
                                <td>{{ $s->provinsi ?: '-' }}</td>
                                <td class="whitespace-nowrap">{{ $s->pic ?: '-' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($leave?->status === 'Approved')
                                        <span class="ui-badge ui-badge-izin">Izin: {{ $leave->jenis }}</span>
                                    @elseif ($leave)
                                        <span class="ui-badge ui-badge-belum">Belum clock-in</span>
                                        <span class="ui-badge ui-badge-telat">Izin menunggu PIC</span>
                                    @else
                                        <span class="ui-badge ui-badge-belum">Belum clock-in</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $missing->links() }}
        @endif
    </section>
</x-layouts.app>
