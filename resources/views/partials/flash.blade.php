@if (session('status'))
    <div class="ui-note ui-note-hadir" role="status" data-flash>{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="ui-note ui-note-belum" role="alert" data-flash>{{ session('error') }}</div>
@endif
