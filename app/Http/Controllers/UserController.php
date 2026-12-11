<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Attendance;
use App\Models\Station;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\PicAccountService;
use App\Support\ColumnFilter;
use App\Support\Pagination;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $role = Roles::normalize($request->query('role'));

        $users = User::query()
            ->with('roles')
            ->withCount('attendances')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('username', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('stasiun', 'like', "%{$search}%")
                ->orWhere('pic', 'like', "%{$search}%")))
            ->when($role, fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->tap(fn ($q) => ColumnFilter::query($q, [
                'nama' => 'name', 'username' => 'username', 'status' => 'status', 'stasiun' => 'stasiun',
                'provinsi' => 'provinsi', 'pic' => 'pic',
                'role' => fn ($q, $term) => $q->whereHas('roles', fn ($r) => $r->where('name', 'like', ColumnFilter::like($term))),
            ]))
            ->orderBy('name')
            ->paginate(Pagination::PER_PAGE)
            ->withQueryString();

        return view('users.index', compact('users', 'search', 'role'));
    }

    /** Buat akun login untuk PIC yang tertulis di kolom PIC sales tetapi belum punya akun. Password hanya tampil sekali. */
    public function generatePicAccounts(PicAccountService $service): RedirectResponse
    {
        $created = $service->generate();

        if ($created === []) {
            return back()->with('status', 'Semua PIC sudah memiliki akun. Tidak ada akun baru yang dibuat.');
        }

        return back()
            ->with('status', count($created).' akun PIC baru dibuat. Catat password-nya sekarang, tidak akan ditampilkan lagi.')
            ->with('pic_created', $created);
    }

    /** Password lama tersimpan sebagai hash dan tidak bisa dibaca. Reset membuat password acak baru yang tampil sekali. */
    public function resetPassword(User $user): RedirectResponse
    {
        $this->guardSuperAdmin($user);
        $plain = Str::lower(Str::random(10));
        $user->forceFill(['password' => $plain])->save();

        return back()
            ->with('status', "Password {$user->username} direset. Catat sekarang, tidak akan ditampilkan lagi.")
            ->with('pic_created', [['nama' => $user->name, 'username' => $user->username, 'password' => $plain]]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User, 'stations' => $this->stationNames(), 'picNames' => User::picNames()]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = new User(collect($data)->except('role')->all());
        // Format ID sama dengan aplikasi lama supaya ekspor tetap konsisten.
        $user->legacy_id = 'USR-'.now('Asia/Jakarta')->format('ymdHis');
        $user->save();
        $user->syncRoles([$data['role']]);

        return redirect()->route('users.index')->with('status', "Akun {$user->username} ditambahkan.");
    }

    public function edit(User $user): View
    {
        $this->guardSuperAdmin($user);

        return view('users.form', ['user' => $user, 'stations' => $this->stationNames(), 'picNames' => User::picNames()]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->guardSuperAdmin($user);
        $data = $request->validated();
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }
        $oldUsername = $user->username;

        DB::transaction(function () use ($user, $data, $oldUsername) {
            $user->fill(collect($data)->except('role')->all())->save();
            $user->syncRoles([$data['role']]);

            // Sama dengan saveUserAdmin di Code.gs: identitas di riwayat absensi ikut diperbarui.
            Attendance::query()->whereRaw('LOWER(username) = ?', [strtolower($oldUsername)])->update([
                'user_id' => $user->id,
                'username' => $user->username,
                'nama_sales' => $user->name,
                'status_sales' => $user->status,
                'provinsi' => $user->provinsi,
                'stasiun' => $user->stasiun,
            ]);
        });

        return redirect()->route('users.index')->with('status', "Akun {$user->username} diperbarui.");
    }

    public function destroy(Request $request, User $user, AccountDeletionService $service): RedirectResponse
    {
        $this->guardSuperAdmin($user);
        if ($user->is($request->user())) {
            return back()->with('error', 'Akun yang sedang dipakai tidak bisa dihapus.');
        }

        $expected = (string) config('starlite.delete_password');
        if ($expected === '') {
            return back()->with('error', 'Password hapus akun belum diatur. Isi ACCOUNT_DELETE_PASSWORD di .env.');
        }
        if (! hash_equals($expected, (string) $request->input('delete_password'))) {
            return back()->with('error', 'Password salah. Akun '.$user->name.' tidak dihapus.');
        }

        $deletedLogs = $service->delete($user);

        return redirect()->route('users.index')
            ->with('status', "Akun {$user->name} dihapus beserta {$deletedLogs} baris absensi, foto, jejak GPS, dan pengajuan izinnya.");
    }

    /** Akun Super Admin dikelola lewat .env dan SuperAdminSeeder, bukan lewat form. */
    private function guardSuperAdmin(User $user): void
    {
        abort_if($user->isSuperAdmin(), 403, 'Akun Super Admin diatur lewat .env dan SuperAdminSeeder.');
    }

    private function stationNames(): array
    {
        return Station::query()->orderBy('nama')->pluck('nama')->all();
    }
}
