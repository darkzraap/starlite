@if (session('status'))
    <div class="ui-note ui-note-hadir" role="status">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="ui-note ui-note-belum" role="alert">{{ session('error') }}</div>
@endif
