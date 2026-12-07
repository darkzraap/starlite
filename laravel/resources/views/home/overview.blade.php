<x-layouts.app title="Ringkasan" breadcrumb="Menu Utama">
    @php
        $isEmpty = $roleCounts->sum() <= 1 && collect($totals)->sum() === 0;
        $fmt = fn ($n) => number_format($n, 0, ',', '.');
    @endphp

    @if ($isEmpty && auth()->user()->can('data.import'))
        <div class="ui-note">
            <div>
                <p class="font-semibold text-ink">Database masih kosong.</p>
                <p class="mt-0.5">Ekspor tiap sheet dari spreadsheet lama sebagai CSV, lalu impor mulai dari Akun, Stasiun, dan Jam Kerja, baru Absensi, Jejak GPS, dan Izin.</p>
                <a href="{{ route('import.index') }}" class="ui-btn ui-btn-primary ui-btn-touch mt-2">Buka Impor Data</a>
            </div>
        </div>
    @endif

    <section class="ui-card" aria-labelledby="akunTitle">
        <div class="ui-card-head">
            <div>
                <h2 id="akunTitle" class="ui-card-title">Isi database</h2>
                <p class="ui-card-sub">Jumlah baris per data yang sudah ada di versi Laravel</p>
            </div>
        </div>
        <dl class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 divide-x divide-y lg:divide-y-0 divide-slate-divider">
            @foreach ($roleCounts as $role => $count)
                <div class="ui-stat">
                    <dt class="ui-stat-label">{{ $role }}</dt>
                    <dd class="ui-stat-value">{{ $fmt($count) }}</dd>
                    <dd class="ui-stat-sub">akun</dd>
                </div>
            @endforeach
            @foreach ($totals as $label => $count)
                <div class="ui-stat">
                    <dt class="ui-stat-label">{{ $label }}</dt>
                    <dd class="ui-stat-value">{{ $fmt($count) }}</dd>
                    <dd class="ui-stat-sub">
                        @if ($label === 'Absensi' && $attendanceRange?->first)
                            {{ \Illuminate\Support\Carbon::parse($attendanceRange->first)->format('d/m/Y') }} s.d. {{ \Illuminate\Support\Carbon::parse($attendanceRange->last)->format('d/m/Y') }}
                        @elseif ($label === 'Izin')
                            {{ $fmt($pendingIzin) }} menunggu
                        @else
                            baris
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    <div class="grid gap-3 lg:grid-cols-2">
        <section class="ui-card" aria-labelledby="migrasiTitle">
            <div class="ui-card-head">
                <div>
                    <h2 id="migrasiTitle" class="ui-card-title">Status pemindahan fitur</h2>
                    <p class="ui-card-sub">Fitur yang belum pindah masih dipakai lewat aplikasi Apps Script</p>
                </div>
            </div>
            <table class="ui-table">
                <thead><tr><th>Fitur</th><th>Tempat dipakai</th></tr></thead>
                <tbody>
                    @foreach ([
                        ['Login dan role akun', true], ['Kelola akun, stasiun, dan akun PIC otomatis', true], ['Jam kerja', true], ['Impor data dari spreadsheet', true],
                        ['Clock-in dan clock-out sales', true], ['Attendance harian, belum clock-in, dan semua database', true],
                        ['Rekap akumulasi per periode', true], ['Absen manual oleh admin', true], ['Peta dan jejak GPS', true],
                        ['Pengajuan dan persetujuan izin', true], ['Hitung gaji', true],
                        ['Statistik kehadiran per PIC', true], ['Salin laporan ke WhatsApp', true],
                    ] as [$feature, $done])
                        <tr>
                            <td>{{ $feature }}</td>
                            <td>
                                @if ($done)
                                    <span class="ui-badge ui-badge-hadir">Laravel</span>
                                @else
                                    <span class="ui-badge">Aplikasi lama</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @can('data.import')
            <section class="ui-card" aria-labelledby="imporTitle">
                <div class="ui-card-head">
                    <div>
                        <h2 id="imporTitle" class="ui-card-title">Impor terakhir</h2>
                        <p class="ui-card-sub">Riwayat lengkap ada di halaman Impor Data</p>
                    </div>
                    <a href="{{ route('import.index') }}" class="ui-btn">Impor Data</a>
                </div>
                <div class="ui-card-body">
                    @if ($lastImport)
                        @include('import.partials.run-summary', ['run' => $lastImport])
                    @else
                        <p class="text-[11.5px] text-slate-muted">Belum ada impor.</p>
                    @endif
                </div>
            </section>
        @endcan
    </div>
</x-layouts.app>
