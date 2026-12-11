<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · STARLITE - DADS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/starlitelogo.png') }}">
    @include('partials.pwa-head')
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
<main class="min-h-screen flex flex-col items-center justify-center p-4">
    <div class="w-full max-w-[360px]">
        <div class="mb-4 flex items-center gap-3 px-1">
            <img src="{{ asset('images/starlitelogo.png') }}" alt="" width="44" height="44" class="size-11 shrink-0 object-contain">
            <img src="{{ asset('images/dads.png') }}" alt="DADS" width="37" height="44" class="h-11 w-auto shrink-0 object-contain">
            <div class="border-l border-slate-divider pl-3">
                <h1 class="text-[15px] font-bold tracking-tight text-ink">STARLITE - DADS</h1>
                <p class="text-[11px] text-red-500">Absensi dan monitoring tim sales lapangan</p>
            </div>
        </div>

        {{-- Hanya di layar HP: sales memasang aplikasinya sejak pertama membuka. --}}
        <div class="mb-3 md:hidden">@include('partials.pwa-install')</div>

        <form method="POST" action="{{ route('login') }}" class="ui-card" novalidate>
            @csrf
            <div class="ui-card-head">
                <h2 class="ui-card-title">Masuk ke akun</h2>
            </div>
            <div class="ui-card-body space-y-3">
                @if ($errors->any())
                    <div class="ui-note ui-note-belum" role="alert">{{ $errors->first() }}</div>
                @endif
                <div>
                    <label for="username" class="ui-label">Username atau email</label>
                    <input id="username" name="username" type="text" class="ui-input" value="{{ old('username') }}"
                           autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus
                           @error('username') aria-invalid="true" @enderror>
                </div>
                <div>
                    <div class="flex items-center justify-between">
                        <label for="password" class="ui-label">Password</label>
                        <button type="button" class="text-[10.5px] font-semibold text-sky-action-deep hover:text-sky-action mb-[3px]"
                                data-toggle-password="password" aria-pressed="false">Lihat</button>
                    </div>
                    <input id="password" name="password" type="password" class="ui-input" autocomplete="current-password" required>
                </div>
                <label class="flex items-center gap-2 text-[11.5px] text-slate-body">
                    <input type="checkbox" name="remember" value="1" class="accent-sky-action" checked>
                    Tetap masuk di perangkat ini
                </label>
                <button type="submit" class="ui-btn ui-btn-primary w-full !h-11 !text-[12.5px]">Masuk</button>
            </div>
        </form>
    </div>
</main>
</body>
</html>
