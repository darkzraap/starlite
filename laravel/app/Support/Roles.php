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

    public const SITE_MANAGER = 'Site Manager';

    public const PIC = 'PIC';

    public const SALES = 'Sales';

    /** Role yang bisa dipilih di form akun dan dibaca dari sheet USERS. */
    public const ALL = [self::ADMIN, self::SITE_MANAGER, self::PIC, self::SALES];

    public const PERMISSIONS = [
        self::ADMIN => [
            'dashboard.view', 'users.manage', 'stations.manage', 'settings.manage', 'data.import',
            'izin.approve', 'izin.view-all', 'izin.manage',
            'attendance.manual', 'gaji.view',
        ],
        self::SITE_MANAGER => ['dashboard.view', 'izin.view-all'],
        self::PIC => ['dashboard.view', 'izin.approve'],
        self::SALES => ['attendance.submit', 'izin.submit'],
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

        return null;
    }
}
