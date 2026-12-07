<dialog id="photoDialog" class="ui-dialog w-[min(560px,calc(100vw-24px))]!" aria-labelledby="photoTitle">
    <div class="ui-sheet-head">
        <h2 id="photoTitle" class="ui-card-title"></h2>
        <button type="button" class="ui-btn ui-btn-touch" data-dialog-close>Tutup</button>
    </div>
    <div class="ui-card-body">
        <p class="text-[11.5px] text-slate-muted" role="status" data-photo-status></p>
        <img alt="" class="mx-auto max-h-[75dvh] max-w-full rounded-md" referrerpolicy="no-referrer" data-photo-large>
    </div>
</dialog>
