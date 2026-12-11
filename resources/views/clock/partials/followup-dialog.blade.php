{{-- Pop up catatan follow up satu prospek ($house). Dibuka tombol data-dialog-open="fuDialog{id}". --}}
<dialog id="fuDialog{{ $house->id }}" class="ui-sheet" aria-labelledby="fuTitle{{ $house->id }}">
    <form method="POST" action="{{ route('clock.house.followup', $house) }}">
        @csrf
        <div class="ui-sheet-head">
            <div class="min-w-0">
                <h2 id="fuTitle{{ $house->id }}" class="ui-card-title truncate">Follow up {{ $house->nama }}</h2>
                <p class="ui-card-sub truncate">{{ $house->isFollowedUp() ? 'Dikirim lagi menggantikan follow up sebelumnya' : 'Tandai prospek ini sudah di-follow up' }}</p>
            </div>
            <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
        </div>
        <div class="ui-card-body space-y-2">
            <div>
                <label for="fuNote{{ $house->id }}" class="mb-1 block text-[11px] font-semibold text-slate-body">Catatan <span class="font-normal text-slate-muted">(boleh dikosongkan)</span></label>
                <textarea id="fuNote{{ $house->id }}" name="catatan" rows="3" maxlength="500" class="ui-input h-auto py-1.5">{{ $house->followup_note }}</textarea>
            </div>
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch w-full justify-center">Simpan follow up</button>
        </div>
    </form>
</dialog>
