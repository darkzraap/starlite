{{-- Jam clock-out. Clock-out susulan terkirim di hari lain, jadi tanggal kirimnya (zona waktu sales) ikut ditampilkan. --}}
@if ($a->jam_out)
    @php $sentAt = $a->isLateOut() ? $a->late_out_at?->timezone(\App\Support\Timezone::forProvinsi($a->provinsi)['tz']) : null; @endphp
    {{ substr($a->jam_out, 0, 5) }}@if ($sentAt)<span class="block text-[10px] font-semibold whitespace-nowrap text-telat-amber" title="Dikirim {{ $sentAt->translatedFormat('j M Y H:i') }}">{{ $sentAt->translatedFormat('j M') }}</span>@endif
@else
    -
@endif
