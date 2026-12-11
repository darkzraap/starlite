{{-- Supaya STARLITE bisa dipasang sebagai aplikasi (PWA) di HP: manifest, ikon, dan warna bar. --}}
<link rel="manifest" href="{{ asset('manifest.json') }}">
<meta name="theme-color" content="#ffffff">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Starlite DADS Attendance">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
{{-- Tawaran pasang dari browser bisa datang sebelum app.js selesai dimuat, jadi ditangkap sejak di <head>. --}}
<script>
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        window.__installPrompt = event;
    });
</script>
