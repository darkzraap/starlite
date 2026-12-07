<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\PermissionRegistrar;

/**
 * Hak akses per akun di luar Sales. Role memberi dasar permission; di sini permission tambahan
 * diberikan langsung ke satu akun (permission langsung Spatie). Hanya Super Admin (permission access.manage).
 */
class AccessController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $users = $this->grantable()
            ->with(['roles', 'permissions'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('username', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('pic', 'like', "%{$search}%")))
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'nama' => 'name', 'username' => 'username',
                'role' => fn ($q, $term) => $q->whereHas('roles', fn ($r) => $r->where('name', 'like', ColumnFilter::like($term))),
                // Kolom ini menampilkan label izin, jadi isian dicocokkan ke label lalu ke nama permission-nya.
                'akses' => function ($q, $term) {
                    $names = collect(Roles::GRANTABLE)->filter(fn ($info, $name) => str_contains(mb_strtolower($info[0].' '.$name), mb_strtolower($term)))->keys();
                    $q->whereHas('permissions', fn ($p) => $p->whereIn('name', $names->all() ?: ['']));
                },
            ]))
            ->orderBy('name')->paginate(Pagination::PER_PAGE)->withQueryString();

        return view('access.index', compact('users', 'search'));
    }

    public function edit(User $user): View
    {
        $this->guard($user);

        return view('access.edit', [
            'user' => $user,
            'fromRole' => $user->getPermissionsViaRoles()->pluck('name')->all(),
            'direct' => $user->getDirectPermissions()->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guard($user);
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:'.implode(',', array_keys(Roles::GRANTABLE))],
        ]);

        $fromRole = $user->getPermissionsViaRoles()->pluck('name')->all();
        $extra = array_values(array_diff($data['permissions'] ?? [], $fromRole));
        $user->syncPermissions($extra);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('access.index')->with('status', "Hak akses {$user->username} disimpan (".count($extra).' tambahan).');
    }

    private function grantable(): Builder
    {
        return User::query()->where(fn ($w) => $w->whereDoesntHave('roles')
            ->orWhereHas('roles', fn ($q) => $q->whereNotIn('name', [Roles::SALES, Roles::SUPER_ADMIN])));
    }

    private function guard(User $user): void
    {
        abort_unless($this->grantable()->whereKey($user->id)->exists(), 404, 'Akun ini tidak memakai hak akses per akun.');
    }
}
