<?php

return [
    /*
     * Akun Super Admin yang dibuat oleh SuperAdminSeeder. Isi di .env, jangan di kode,
     * supaya password tidak ikut tersimpan di repository.
     */
    'super_admin' => [
        'email' => env('SUPER_ADMIN_EMAIL'),
        'username' => env('SUPER_ADMIN_USERNAME', 'superadmin'),
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    /*
     * Password yang diminta saat menghapus akun di halaman Akun. Isi di .env; kosong berarti hapus akun ditolak.
     */
    'delete_password' => env('ACCOUNT_DELETE_PASSWORD'),
];
