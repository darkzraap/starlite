{{-- Tombol keputusan satu pengajuan izin. $l = LeaveRequest. --}}
@if ($l->status === 'Pending' || $isAdmin)
    <form method="POST" action="{{ route('izin.decide', $l) }}" class="flex flex-wrap items-center gap-1">
        @csrf
        <label for="catatan-{{ $suffix }}-{{ $l->id }}" class="sr-only">Catatan untuk {{ $l->nama_sales }}</label>
        <input id="catatan-{{ $suffix }}-{{ $l->id }}" name="catatan" maxlength="300" class="ui-input !w-full sm:!w-28" placeholder="Catatan">
        @if ($l->status !== 'Approved')<button name="keputusan" value="Approved" class="ui-btn ui-btn-primary ui-btn-touch">Setujui</button>@endif
        @if ($l->status !== 'Rejected')<button name="keputusan" value="Rejected" class="ui-btn ui-btn-danger ui-btn-touch">Tolak</button>@endif
        @if ($isAdmin && $l->status !== 'Pending')<button name="keputusan" value="Pending" class="ui-btn ui-btn-touch">Reset</button>@endif
    </form>
@endif
@if ($canManage)
    <button type="button" class="ui-btn ui-btn-danger mt-1" data-confirm="Data izin {{ $l->nama_sales }} ({{ $l->jumlah_hari }} hari) dihapus permanen." data-confirm-title="Hapus data izin?" data-confirm-action="{{ route('izin.destroy', $l) }}">Hapus</button>
@endif
