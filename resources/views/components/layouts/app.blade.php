@php
    $me = auth()->user();
    $isSales = $me->hasRole(\App\Support\Roles::SALES);
    // 'can' = permission yang dibutuhkan, 'sales' = hanya untuk akun Sales, 'all' = semua akun (Sales membukanya dari tombol di header).
    $nav = collect([
        ['route' => 'attendance.overview', 'match' => 'attendance.overview', 'label' => 'Ringkasan', 'short' => 'Ringkasan', 'icon' => 'fa-chart-column', 'can' => 'dashboard.view', 'section' => 'Data Harian'],
        ['route' => 'attendance.index', 'match' => 'attendance.index', 'label' => 'Attendance Harian', 'short' => 'Harian', 'icon' => 'fa-calendar-check', 'can' => 'dashboard.view', 'section' => 'Data Harian'],
        ['route' => 'attendance.missing', 'match' => 'attendance.missing', 'label' => 'Belum Clock-In', 'short' => 'Belum In', 'icon' => 'fa-user-clock', 'can' => 'dashboard.view', 'section' => 'Data Harian'],
        ['route' => 'peta.index', 'match' => 'peta.*', 'label' => 'Peta Rute', 'short' => 'Peta', 'icon' => 'fa-map-location-dot', 'can' => 'dashboard.view', 'section' => 'Data Harian'],
        ['route' => 'pic-stats.index', 'match' => 'pic-stats.*', 'label' => 'Statistik PIC', 'short' => 'PIC', 'icon' => 'fa-people-group', 'can' => 'gaji.view', 'section' => 'Data Harian'],
        ['route' => 'attendance.odp-history', 'match' => 'attendance.odp-history', 'label' => 'Histori Kunjungan ODP', 'short' => 'Kunjungan', 'icon' => 'fa-location-dot', 'can' => 'dashboard.view', 'section' => 'Histori ODP & Rumah'],
        ['route' => 'attendance.prospects', 'match' => 'attendance.prospects', 'label' => 'Prospek Rumah', 'short' => 'Prospek', 'icon' => 'fa-house-user', 'can' => 'dashboard.view', 'section' => 'Histori ODP & Rumah'],
        ['route' => 'izin.index', 'match' => 'izin.index', 'label' => 'Pengajuan Izin', 'short' => 'Izin', 'icon' => 'fa-envelope-open-text', 'can' => ['izin.approve', 'izin.view-all'], 'section' => 'Data Pengajuan Izin & Absensi Manual'],
        ['route' => 'manual.index', 'match' => 'manual.*', 'label' => 'Absen Manual', 'short' => 'Manual', 'icon' => 'fa-pen-to-square', 'can' => 'attendance.manual', 'section' => 'Data Pengajuan Izin & Absensi Manual'],
        ['route' => 'rekap.index', 'match' => 'rekap.*', 'label' => 'Rekap Akumulasi', 'short' => 'Rekap', 'icon' => 'fa-table-list', 'can' => 'dashboard.view', 'section' => 'Data Keseluruhan & Gaji Sales'],
        ['route' => 'gaji.index', 'match' => 'gaji.*', 'label' => 'Hitung Gaji', 'short' => 'Gaji', 'icon' => 'fa-money-bill-wave', 'can' => 'gaji.view', 'section' => 'Data Keseluruhan & Gaji Sales'],
        ['route' => 'attendance.all', 'match' => 'attendance.all', 'label' => 'Semua Database', 'short' => 'Semua', 'icon' => 'fa-database', 'can' => 'dashboard.view', 'section' => 'Data Keseluruhan & Gaji Sales'],
        ['route' => 'odp.index', 'match' => 'odp.*', 'label' => 'ODP Track', 'short' => 'ODP', 'icon' => 'fa-network-wired', 'can' => 'data.import', 'section' => 'Jaringan'],
        ['route' => 'odp-maps.index', 'match' => 'odp-maps.*', 'label' => 'ODP Maps', 'short' => 'Maps', 'icon' => 'fa-map-pin', 'can' => [], 'all' => true, 'section' => 'Jaringan'],
        ['route' => 'users.index', 'match' => 'users.*', 'label' => 'Akun', 'short' => 'Akun', 'icon' => 'fa-users', 'can' => 'users.manage', 'section' => 'Pengaturan & Kelola'],
        ['route' => 'access.index', 'match' => 'access.*', 'label' => 'Hak Akses', 'short' => 'Akses', 'icon' => 'fa-user-shield', 'can' => 'access.manage', 'section' => 'Pengaturan & Kelola'],
        ['route' => 'stations.index', 'match' => 'stations.*', 'label' => 'Stasiun', 'short' => 'Stasiun', 'icon' => 'fa-train', 'can' => 'stations.manage', 'section' => 'Pengaturan & Kelola'],
        ['route' => 'settings.edit', 'match' => 'settings.*', 'label' => 'Jam Kerja', 'short' => 'Jam Kerja', 'icon' => 'fa-clock', 'can' => 'settings.manage', 'section' => 'Pengaturan & Kelola'],
        ['route' => 'import.index', 'match' => 'import.*', 'label' => 'Impor Data', 'short' => 'Impor', 'icon' => 'fa-file-import', 'can' => 'data.import', 'section' => 'Migrasi'],
    ])->filter(fn ($item) => match (true) {
        isset($item['all']) => true,
        isset($item['sales']) => $isSales,
        default => $me->canAny((array) $item['can']),
    });
    // Bar bawah HP: empat slot tetap dengan tombol Menu di tengah. Menu yang tidak boleh dibuka akun ini
    // jadi slot kosong, supaya tombol Menu tetap di tengah. Akun dengan menu sedikit cukup tombol Menu di header.
    $bottomKeys = ['attendance.index', 'attendance.missing', 'izin.index', 'users.index'];
    $byRoute = $nav->keyBy('route');
    $bottom = collect($bottomKeys)->map(fn ($key) => $byRoute->get($key));
    $hasBottomNav = $bottom->filter()->count() >= 3;
    // Angka kecil merah di kanan atas menu (permintaan pengguna): sudah clock-in, belum clock-in, izin menunggu keputusan.
    $navCounts = $isSales ? [] : app(\App\Support\NavCounts::class)->for($me);
    $countHint = ['attendance.index' => 'sales sudah clock-in hari ini', 'attendance.missing' => 'sales belum clock-in hari ini', 'izin.index' => 'izin menunggu keputusan'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'STARLITE' }} · STARLITE</title>
    <link rel="icon" type="image/png" href="{{ asset('images/starlitelogo.png') }}">
    @include('partials.pwa-head')
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen {{ $hasBottomNav ? 'has-bottom-nav' : '' }} {{ $isSales ? 'no-sidebar' : '' }}">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[2000] ui-btn">Lewati ke konten</a>

<div class="flex min-h-screen">
    @unless ($isSales)
    <div id="sidebarBackdrop" class="hidden fixed inset-0 bg-ink/40 z-[1002] md:hidden" data-sheet-close></div>

    <aside id="appSidebar" class="md:sticky md:top-0 md:h-screen w-60 shrink-0 bg-surface border-r border-slate-edge flex flex-col" aria-label="Menu utama">
        <div class="sheet-handle" aria-hidden="true"></div>
        <div class="px-4 py-3 border-b border-slate-divider flex items-center justify-between">
            <div class="flex min-w-0 items-center gap-2.5">
                <img src="{{ asset('images/starlitelogo.png') }}" alt="" width="28" height="28" class="size-7 shrink-0 object-contain">
                <img src="{{ asset('images/dads.png') }}" alt="DADS" width="23" height="28" class="h-7 w-auto shrink-0 object-contain">
                <div class="border-l border-slate-divider pl-2.5">
                    <span class="block text-sm font-bold tracking-tight text-ink leading-tight">STARLITE</span>
                    <span class="block text-[10px] font-semibold text-slate-muted leading-tight">Field Ops &amp; Presensi</span>
                </div>
            </div>
            <button type="button" class="md:hidden ui-btn" data-sheet-close aria-label="Tutup menu">Tutup</button>
            <button type="button" id="sidebarCollapseBtn" class="hidden md:inline-flex ui-btn !h-7 !px-2" data-sidebar-collapse="hide" aria-label="Sembunyikan sidebar" title="Sembunyikan sidebar">
                <i class="fa-solid fa-angles-left text-[11px]" aria-hidden="true"></i>
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-2.5">
            @foreach ($nav->groupBy('section') as $section => $items)
                <details class="nav-group" data-nav-group="{{ $section }}" open>
                    <summary class="ui-nav-section">{{ $section }}</summary>
                    <div class="space-y-0.5">
                        @foreach ($items as $item)
                            <a href="{{ route($item['route']) }}" class="ui-nav-item" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                                <i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i>
                                <span>{{ $item['label'] }}@isset($navCounts[$item['route']])<sup class="ui-nav-count" title="{{ $navCounts[$item['route']] }} {{ $countHint[$item['route']] }}">{{ number_format($navCounts[$item['route']], 0, ',', '.') }}<span class="sr-only"> {{ $countHint[$item['route']] }}</span></sup>@endisset</span>
                            </a>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </nav>

        <div class="border-t border-slate-divider px-4 py-3 flex items-center justify-between gap-2">
            <div class="min-w-0">
                <p class="text-[12px] font-semibold text-ink truncate">{{ $me->name }}</p>
                <p class="text-[10.5px] text-slate-muted truncate"><span class="mono">{{ $me->username }}</span> · {{ $me->roleName() ?? 'Tanpa role' }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="ui-btn">Keluar</button>
            </form>
        </div>
    </aside>
    @endunless

    <div class="flex-1 min-w-0 flex flex-col">
        <header class="h-[3.25rem] bg-surface border-b border-slate-edge px-3 md:px-5 flex items-center gap-3 sticky top-0 z-[900]">
            @if ($isSales)
                <img src="{{ asset('images/starlitelogo.png') }}" alt="STARLITE" width="28" height="28" class="size-7 shrink-0 object-contain">
                <img src="{{ asset('images/dads.png') }}" alt="DADS" width="23" height="28" class="h-7 w-auto shrink-0 object-contain">
            @else
            <button type="button" id="sidebarShowBtn" class="ui-btn !h-7 !px-2" data-sidebar-collapse="show" aria-label="Tampilkan sidebar" title="Tampilkan sidebar">
                <i class="fa-solid fa-bars text-[11px]" aria-hidden="true"></i>
            </button>
            @unless ($hasBottomNav)
                <button type="button" class="md:hidden ui-btn ui-btn-touch" data-sheet-toggle aria-controls="appSidebar" aria-expanded="false">Menu</button>
            @endunless
            @endif
            <div class="min-w-0 flex-1">
                @isset($breadcrumb)
                    <p class="hidden md:block text-[10.5px] text-slate-muted leading-tight">{{ $breadcrumb }}</p>
                @endisset
                <h1 class="text-[13px] font-bold text-ink truncate leading-tight">{{ $title ?? 'STARLITE' }}</h1>
            </div>
            {{ $actions ?? '' }}
            @if ($isSales)
                {{-- Sales tidak punya sidebar: halaman lain dibuka dari sini, kecuali halaman yang sedang dibuka. --}}
                @foreach ([['clock.show', 'Absen', 'clock.*'], ['odp-maps.index', 'Maps', 'odp-maps.*'], ['sales.prospects', 'Prospek', 'sales.prospects']] as [$salesRoute, $salesLabel, $salesMatch])
                    @unless (request()->routeIs($salesMatch))
                        <a href="{{ route($salesRoute) }}" class="ui-btn ui-btn-touch">{{ $salesLabel }}</a>
                    @endunless
                @endforeach
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="ui-btn ui-btn-touch">Keluar</button></form>
            @endif
        </header>

        <main id="main" class="flex-1 w-full {{ $isSales ? 'max-w-xl' : 'max-w-[1600px]' }} mx-auto p-3 md:px-5 md:py-4 space-y-3">
            @include('partials.flash')
            {{ $slot }}
        </main>
    </div>
</div>

@if ($hasBottomNav)
    <nav id="mobileBottomNav" class="grid-cols-5" aria-label="Navigasi bawah">
        @foreach ($bottom as $i => $item)
            @if ($i === 2)
                <button type="button" class="bn-menu" data-sheet-toggle aria-controls="appSidebar" aria-expanded="false">
                    <span class="bn-circle"><i class="fa-solid fa-bars" aria-hidden="true"></i></span>
                    Menu
                </button>
            @endif
            @if ($item)
                <a href="{{ route($item['route']) }}" class="bn-item" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                    <i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i>
                    {{ $item['short'] }}
                    @isset($navCounts[$item['route']])
                        @php $n = $navCounts[$item['route']]; @endphp
                        <span class="bn-count">
                            {{ $n > 99 ? '99+' : $n }}<span class="sr-only"> {{ $countHint[$item['route']] }}</span>
                        </span>
                    @endisset
                </a>
            @else
                <span aria-hidden="true"></span>
            @endif
        @endforeach
    </nav>
@endif

<dialog id="pageLoading" class="ui-loading" aria-labelledby="pageLoadingText">
    <span class="size-5 animate-spin rounded-full border-2 border-slate-edge border-t-sky-action" aria-hidden="true"></span>
    <span id="pageLoadingText" class="text-[12px] font-semibold text-ink">Memuat halaman...</span>
</dialog>

<dialog id="confirmDialog" class="ui-dialog m-auto" aria-labelledby="confirmTitle">
    <form method="POST" action="">
        @csrf
        @method('DELETE')
        <div class="ui-card-head"><h2 id="confirmTitle" class="ui-card-title" data-confirm-title>Yakin?</h2></div>
        <p class="ui-card-body text-[12px] text-slate-body" data-confirm-body></p>
        <div class="px-3 pb-3" data-confirm-password-field hidden>
            <label for="confirmPassword" class="mb-1 block text-[11px] font-semibold text-slate-body">Password untuk menghapus</label>
            <input id="confirmPassword" type="password" name="delete_password" class="ui-input" autocomplete="off" required disabled>
        </div>
        <div class="px-3 pb-3 flex justify-end gap-2">
            <button type="button" class="ui-btn ui-btn-touch" data-confirm-cancel>Batal</button>
            <button type="submit" class="ui-btn ui-btn-danger-solid ui-btn-touch" data-confirm-ok>Hapus</button>
        </div>
    </form>
</dialog>
</body>
</html>
