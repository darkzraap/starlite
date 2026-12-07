# STARLITE (Laravel)

Versi Laravel dari aplikasi absensi STARLITE yang sebelumnya berjalan di Google Apps Script + Google Sheets.
File Apps Script lama ada di folder induk dan masih dipakai untuk fitur yang belum dipindah.

## Yang sudah ada

- Login dengan username atau email + password. Role lewat `spatie/laravel-permission`: Super Admin, Admin, Site Manager, PIC, Sales.
- **Absen sales** (`/absen`): clock-in dan clock-out dengan foto selfie dan GPS. Jam dihitung di server menurut zona waktu provinsi (WIB/WITA/WIT). Foto diperkecil dengan `intervention/image` dan disimpan di disk privat.
- **Rute GPS**: titik awal dan akhir dicatat server; di antaranya HP mengirim titik tiap ada pergerakan dan tiap 45 detik. Bila GPS terputus, clock-out dikunci sampai disambung ulang.
- **Izin** (`/izin`): sales mengajukan satu atau rentang tanggal; PIC dan Admin menyetujui atau menolak di `/izin/kelola`; Admin bisa reset dan hapus; Site Manager hanya melihat.
- **Pemantauan**: Attendance Harian (`/attendance`), Belum Clock-In, Semua Database (`/attendance/semua`), Rekap Akumulasi (`/rekap`), dan Peta Rute (`/peta`, Leaflet + OpenStreetMap). PIC hanya melihat sales di bawahnya.
- **Statistik PIC** (`/statistik-pic`, Admin) dan tombol **Salin ke WhatsApp** di Attendance Harian dan Belum Clock-In.
- **Admin**: Absen Manual (`/attendance/manual`), Hitung Gaji (`/gaji`, termasuk tanggal masuk), kelola akun dan stasiun, akun PIC otomatis, dan jam kerja.
- Halaman **Impor Data** (`/import`): memindahkan isi 6 sheet lama (USERS, STASIUN, SETTINGS, ABSENSI, GPS_TRACKS, IZIN) dari CSV ke database.

Semua fitur aplikasi lama sudah dipindah.

## Kebutuhan

PHP 8.3+ dengan ekstensi GD, Composer, Node 20+, MySQL 8 / MariaDB 10.6+. Peta memuat ubin dari tile.openstreetmap.org di browser pengguna, jadi butuh internet.

## Pemasangan

```sh
composer install
npm install
npm run build

cp .env.example .env        # isi DB_* dan SUPER_ADMIN_* (lihat di bawah)
php artisan key:generate
php artisan migrate --seed  # tabel, role/permission, jam kerja bawaan, akun Super Admin
php artisan serve
```

### Akun Super Admin

Akun Super Admin dibuat oleh `SuperAdminSeeder` dari nilai di `.env`, jadi password tidak tersimpan di kode:

```dotenv
SUPER_ADMIN_EMAIL=
SUPER_ADMIN_USERNAME=
SUPER_ADMIN_NAME="Super Admin STARLITE"
SUPER_ADMIN_PASSWORD=
```

Jalankan ulang kapan saja dengan `php artisan db:seed --class=SuperAdminSeeder`. Seeder ini juga mengembalikan password ke nilai di `.env`.
Super Admin mendapat semua izin, dan akunnya tidak bisa diubah atau dihapus dari halaman Akun.

Admin tambahan bisa dibuat dengan `php artisan starlite:admin <username>`. Password akan ditanyakan.

## Memindahkan data dari spreadsheet

1. Di Google Sheets, buka satu tab (mis. `USERS`), lalu pilih **File > Download > Comma-separated values (.csv)**. Ulangi untuk tiap tab.
2. Masuk sebagai Admin, buka **Impor Data**, pilih jenis data, unggah file, lalu periksa pratinjau.
3. Urutan yang disarankan: Akun, Stasiun, Jam Kerja, lalu Absensi, Jejak GPS, Izin. Absensi dan Izin ditautkan ke akun lewat Username.

Catatan:

- Tidak ada yang disimpan sebelum tombol **Impor N baris** ditekan. Semua baris valid disimpan dalam satu transaksi. Baris yang gagal dilewati dan alasannya tampil di pratinjau.
- Baris dicocokkan lewat kolom ID (ID_User, ID_Stasiun, ID_Absen, ID_Izin; GPS lewat ID_Absen + Username), jadi file yang sama aman diimpor ulang.
- Password dari sheet USERS disimpan ter-hash (bcrypt). Password kosong pada akun yang sudah ada tidak mengubah password lama.
- Link foto Google Drive di ABSENSI disimpan apa adanya dan fotonya tetap di Drive. Foto absen baru disimpan di `storage/app/private/absensi`.

## Kode yang penting

| Bagian | Lokasi |
| --- | --- |
| Definisi role & permission | `app/Support/Roles.php`, `database/seeders/RolesSeeder.php` |
| Clock-in / clock-out | `app/Services/AttendanceService.php`, `app/Http/Controllers/Sales/ClockController.php` |
| Rute GPS (server, HP, peta) | `app/Services/GpsTrackService.php`, `resources/js/tracker.js`, `app/Http/Controllers/GpsMapController.php`, `resources/js/map.js` |
| Izin | `app/Services/LeaveService.php` |
| Hitung gaji (aturan HC dan tier) | `app/Support/GajiCalculator.php` |
| Rekap akumulasi | `app/Services/RekapService.php` |
| Statistik PIC dan laporan WhatsApp | `app/Services/PicStatsService.php`, `app/Support/WhatsAppReport.php` |
| Absen manual dan akun PIC otomatis | `app/Services/ManualAttendanceService.php`, `app/Services/PicAccountService.php` |
| Pemantauan harian | `app/Http/Controllers/AttendanceController.php`, `app/Support/SalesScope.php` |
| Zona waktu per provinsi | `app/Support/Timezone.php` |
| Parser nilai sel sheet (tanggal, jam, angka) | `app/Support/SheetValue.php` |
| Pembaca CSV (League\Csv) | `app/Imports/CsvFile.php` |
| Aturan per sheet | `app/Imports/*Import.php` |
| Alur pratinjau dan impor | `app/Imports/ImportService.php`, `app/Http/Controllers/ImportController.php` |
| Token warna dan komponen `ui-*` (Tailwind v4) | `resources/css/app.css` (mengikuti `../DESIGN.md`) |

## Tes

```sh
php artisan test
```
