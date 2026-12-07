<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sheet STASIUN
        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->string('legacy_id', 40)->nullable()->unique();
            $table->string('kota', 100);
            $table->string('nama')->unique();
            $table->timestamps();
        });

        // Sheet SETTINGS (MAX_CLOCK_IN, MIN_CLOCK_OUT)
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        // Sheet ABSENSI. Kolom identitas sales disalin per baris seperti di sheet,
        // supaya riwayat tetap utuh walau akunnya sudah dihapus.
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->string('legacy_id', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('tanggal')->index();
            $table->string('username', 60)->index();
            $table->string('nama_sales')->nullable();
            $table->string('status_sales', 40)->nullable();
            $table->string('provinsi', 100)->nullable();
            $table->string('stasiun')->nullable();

            $table->time('jam_in')->nullable();
            $table->string('status_in', 30)->nullable();
            $table->string('koordinat_in', 80)->nullable();
            $table->text('maps_in')->nullable();
            $table->text('foto_in')->nullable();

            $table->time('jam_out')->nullable();
            $table->string('status_out', 30)->nullable();
            $table->string('koordinat_out', 80)->nullable();
            $table->text('maps_out')->nullable();
            $table->text('foto_out')->nullable();

            $table->text('stasiun_in')->nullable();
            $table->unsignedInteger('target_visit')->nullable();
            $table->text('visit_kemana_in')->nullable();
            $table->unsignedInteger('target_closing_hc')->nullable();
            $table->text('stasiun_out')->nullable();
            $table->text('visit_kemana_out')->nullable();
            $table->unsignedInteger('aktual_wo')->nullable();
            $table->unsignedInteger('aktual_hc')->nullable();
            $table->unsignedInteger('pending_wo')->nullable();
            $table->text('cid_list')->nullable();
            $table->timestamps();

            $table->index(['username', 'tanggal']);
        });

        // Sheet GPS_TRACKS: satu baris per absen per sales.
        Schema::create('gps_tracks', function (Blueprint $table) {
            $table->id();
            $table->string('attendance_legacy_id', 40);
            $table->date('tanggal')->nullable()->index();
            $table->string('username', 60);
            $table->string('nama_sales')->nullable();
            $table->string('status_koneksi', 30)->nullable();
            $table->dateTime('last_sync')->nullable();
            $table->unsignedInteger('total_titik')->default(0);
            $table->decimal('total_jarak_km', 10, 3)->default(0);
            $table->json('waypoints')->nullable();
            $table->timestamps();

            $table->unique(['attendance_legacy_id', 'username']);
        });

        // Sheet IZIN
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->string('legacy_id', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('diajukan_pada')->nullable();
            $table->string('username', 60)->index();
            $table->string('nama_sales')->nullable();
            $table->string('pic')->nullable();
            $table->string('stasiun')->nullable();
            $table->string('provinsi', 100)->nullable();
            // Daftar tanggal izin (Y-m-d), boleh tidak berurutan seperti di sheet.
            $table->json('tanggal_izin');
            $table->unsignedSmallInteger('jumlah_hari')->default(0);
            $table->string('jenis', 60)->nullable();
            $table->text('keterangan')->nullable();
            $table->string('status', 20)->default('Pending')->index();
            $table->string('diproses_oleh')->nullable();
            $table->dateTime('diproses_pada')->nullable();
            $table->text('catatan')->nullable();
            $table->text('riwayat')->nullable();
            $table->timestamps();
        });

        // Riwayat impor CSV.
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('target', 30);
            $table->string('filename');
            $table->string('mode', 20);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('created_rows')->default(0);
            $table->unsignedInteger('updated_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('gps_tracks');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('stations');
    }
};
