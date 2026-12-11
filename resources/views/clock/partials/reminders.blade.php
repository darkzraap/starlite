{{--
    Pengingat prospek: prospek milik sales ini yang tanggal visit kembalinya sudah dekat atau baru terlewat dan belum di-follow up.
    Tidak tampil kalau tidak ada. Data dari OdpHouseService::reminders().
--}}
@if ($reminders->isNotEmpty())
    <section class="ui-card" aria-labelledby="reminderTitle">
        <div class="ui-card-head">
            <h2 id="reminderTitle" class="ui-card-title">Pengingat prospek <span class="ui-badge ml-1 tabular-nums">{{ $reminders->count() }}</span></h2>
            <a href="{{ route('sales.prospects') }}" class="text-[11px] font-semibold text-sky-action">Riwayat</a>
        </div>
        <ul class="divide-y divide-slate-divider">
            @foreach ($reminders as $house)
                @include('clock.partials.prospect-row', ['today' => $now->toDateString()])
            @endforeach
        </ul>
    </section>
@endif
