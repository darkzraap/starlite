{{-- Baris pengganti saat filter kolom tidak menemukan apa pun. Tabel tetap tampil supaya isian filter bisa diubah atau di-reset. --}}
@if ($rows->isEmpty())
    <tr>
        <td colspan="{{ $colspan }}" class="py-4 text-center text-slate-muted">Tidak ada baris yang cocok dengan filter kolom. Ubah isian filter atau tekan Reset.</td>
    </tr>
@endif
