<x-layouts.app title="Atur Hak Akses" breadcrumb="Pengaturan & Kelola">
    <form method="POST" action="{{ route('access.update', $user) }}" class="ui-card max-w-3xl">
        @csrf
        @method('PUT')
        <div class="ui-card-head">
            <div>
                <h2 class="ui-card-title">{{ $user->name }} <span class="mono font-medium text-slate-muted">{{ $user->username }}</span></h2>
                <p class="ui-card-sub">Role {{ $user->roleName() ?? 'tanpa role' }}. Akses dari role terkunci; centang akses lain untuk menambahkannya ke akun ini.</p>
            </div>
        </div>
        <ul class="divide-y divide-slate-divider">
            @foreach (\App\Support\Roles::GRANTABLE as $permission => [$label, $hint])
                @php $locked = in_array($permission, $fromRole, true); @endphp
                <li>
                    <label class="flex min-h-11 cursor-pointer items-start gap-2.5 px-3 py-2 {{ $locked ? 'cursor-default bg-page-ground' : 'hover:bg-page-ground' }}">
                        <input type="checkbox" name="permissions[]" value="{{ $permission }}" class="mt-0.5 size-4 accent-sky-action"
                               @checked($locked || in_array($permission, $direct, true)) @disabled($locked)>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[12px] font-semibold text-ink">{{ $label }}</span>
                            <span class="block text-[10.5px] text-slate-muted">{{ $hint }}</span>
                        </span>
                        @if ($locked)<span class="ui-badge">Dari role</span>@endif
                    </label>
                </li>
            @endforeach
        </ul>
        <div class="ui-card-body flex justify-end gap-2 border-t border-slate-divider">
            <a href="{{ route('access.index') }}" class="ui-btn ui-btn-touch">Batal</a>
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-touch">Simpan hak akses</button>
        </div>
    </form>
</x-layouts.app>
