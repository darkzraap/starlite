{{-- Thumbnail foto absen. Tanpa JS, atau jika gambar gagal dimuat, tautan membuka foto asli di tab baru. --}}
@php $label = $type === 'in' ? 'Masuk' : 'Pulang'; @endphp
<a href="{{ route('attendance.photo', [$a, $type]) }}" target="_blank" rel="noopener" class="ui-thumb"
   data-photo="{{ route('attendance.photo', [$a, $type, 'preview' => 1]) }}" data-photo-title="Foto {{ strtolower($label) }}: {{ $a->nama_sales }}">
    <img src="{{ route('attendance.photo', [$a, $type, 'preview' => 1]) }}" alt="" width="36" height="36" loading="lazy" referrerpolicy="no-referrer">
    <span>{{ $label }}</span>
</a>
