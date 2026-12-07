<?php

namespace App\Services;

use App\Models\User;
use App\Support\PicMatcher;
use App\Support\Roles;
use Illuminate\Support\Str;

/**
 * Membuat akun login untuk tiap nama PIC yang tertulis di kolom PIC sales tetapi belum punya akun ber-role PIC
 * (generatePicAccounts di Code.gs). Password acak hanya ditampilkan sekali saat dibuat karena disimpan ter-hash.
 */
class PicAccountService
{
    /** @return list<array{nama: string, username: string, password: string}> */
    public function generate(): array
    {
        $users = User::query()->with('roles')->get();
        $used = $users->pluck('username')->map(fn ($u) => strtolower($u))->flip()->all();

        $existing = [];
        $wanted = [];
        foreach ($users as $u) {
            if ($u->hasRole(Roles::PIC)) {
                $existing[$this->key($u->picName())] = true;
            } elseif ($u->hasRole(Roles::SALES)) {
                foreach (PicMatcher::split($u->pic) as $name) {
                    $wanted[$this->key($name)] ??= ['name' => $name, 'provinsi' => $u->provinsi, 'stasiun' => $u->stasiun];
                }
            }
        }
        ksort($wanted);

        $created = [];
        $seq = 0;
        foreach ($wanted as $key => $info) {
            if (isset($existing[$key])) {
                continue;
            }

            $base = 'pic.'.(preg_replace('/[^a-z0-9]+/', '', strtolower($info['name'])) ?: 'leader');
            $username = $base;
            for ($n = 2; isset($used[$username]); $n++) {
                $username = $base.$n;
            }
            $used[$username] = true;

            $password = Str::lower(Str::random(8));
            $user = new User([
                'username' => $username, 'name' => $info['name'], 'password' => $password,
                'status' => 'Inhouse', 'provinsi' => $info['provinsi'] ?: '-', 'stasiun' => $info['stasiun'] ?: '-', 'pic' => $info['name'],
            ]);
            $user->legacy_id = 'USR-'.now('Asia/Jakarta')->format('ymdHis').str_pad((string) ++$seq, 2, '0', STR_PAD_LEFT);
            $user->save();
            $user->syncRoles([Roles::PIC]);

            $created[] = ['nama' => $info['name'], 'username' => $username, 'password' => $password];
        }

        return $created;
    }

    private function key(string $name): string
    {
        return preg_replace('/\s+/', ' ', strtolower(trim($name)));
    }
}
