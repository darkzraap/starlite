<?php

namespace App\Support;

/**
 * Role dan permission STARLITE (Spatie). Nama role sama persis dengan kolom Role di sheet USERS.
 */
final class Roles
{
    /** Pemilik sistem. Tidak ada di sheet USERS, dibuat lewat SuperAdminSeeder, lolos semua permission. */
    public const SUPER_ADMIN = 'Super Admin';

    public const ADMIN = 'Admin';

    public const PIC = 'PIC';

    public const SALES = 'Sales';

    /** Akun lihat-saja: hanya bisa membuka ODP Maps (semua stasiun). */
    public const ODP_VIEW = 'ODPView';

    /** Role yang bisa dipilih di form akun dan dibaca dari sheet USERS. */
    public const ALL = [self::ADMIN, self::PIC, self::SALES, self::ODP_VIEW];

    /** Nama role lama di sheet USERS yang sudah tidak dipakai, dibaca sebagai role penggantinya. */
    public const ALIASES = ['site manager' => self::PIC];

    public const PERMISSIONS = [
        self::ADMIN => [
            'dashboard.view', 'users.manage', 'stations.manage', 'settings.manage', 'data.import',
            'izin.approve', 'izin.view-all', 'izin.manage',
            'attendance.manual', 'gaji.view',
        ],
        self::PIC => ['dashboard.view', 'izin.approve'],
        self::SALES => ['attendance.submit', 'izin.submit'],
        // Tanpa permission: ODP Maps terbuka untuk semua akun yang login, halaman lain tertutup.
        self::ODP_VIEW => [],
    ];

    /** Permission yang hanya diberikan lewat menu Hak Akses (tidak ada di role mana pun). */
    public const EXTRA = ['access.manage'];

    /** Permission yang bisa diberikan per akun lewat Hak Akses: nama => [label, keterangan]. Permission khusus Sales tidak ada di sini. */
    public const GRANTABLE = [
        'dashboard.view' => ['Pantau absensi', 'Attendance Harian, Belum Clock-In, Peta Rute, Rekap, Semua Database'],
        'izin.view-all' => ['Lihat semua izin', 'Daftar pengajuan izin seluruh sales, tanpa hak memutuskan'],
        'izin.approve' => ['Setujui izin', 'Menyetujui atau menolak izin (PIC hanya untuk timnya)'],
        'izin.manage' => ['Kelola izin', 'Reset status dan hapus pengajuan izin'],
        'attendance.manual' => ['Absen manual', 'Mengisi clock-in atau clock-out atas nama sales'],
        'gaji.view' => ['Gaji dan statistik PIC', 'Hitung Gaji, tanggal masuk, Statistik PIC'],
        'users.manage' => ['Kelola akun', 'Tambah, ubah, hapus akun dan reset password'],
        'stations.manage' => ['Kelola stasiun', 'Daftar stasiun dan koordinatnya'],
        'settings.manage' => ['Jam kerja', 'Pengaturan jam masuk dan pulang'],
        'data.import' => ['Impor data dan ODP Track', 'Impor CSV dari spreadsheet ke database, serta lihat, ubah, dan impor ODP Track'],
    ];

    /** Cocokkan teks role dari sheet (huruf besar/kecil bebas) ke nama role resmi. */
    public static function normalize(?string $value): ?string
    {
        $needle = strtolower(trim((string) $value));
        foreach (self::ALL as $role) {
            if (strtolower($role) === $needle) {
                return $role;
            }
        }

        return self::ALIASES[$needle] ?? null;
    }
}
