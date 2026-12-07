@php
    [$cls, $label] = match ($status) {
        'Approved' => ['ui-badge-hadir', 'Disetujui'],
        'Rejected' => ['ui-badge-belum', 'Ditolak'],
        'Cancelled' => ['', 'Dibatalkan'],
        default => ['ui-badge-telat', 'Menunggu'],
    };
@endphp
<span class="ui-badge {{ $cls }}">{{ $label }}</span>
