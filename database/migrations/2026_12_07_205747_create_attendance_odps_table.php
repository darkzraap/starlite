<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ODP yang direncanakan saat clock-in (planned) dan yang benar-benar dikunjungi (punya evidence).
        Schema::create('attendance_odps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            // Kode, stasiun, dan titik ODP disalin supaya riwayat tetap terbaca walau data ODP diubah atau dihapus.
            $table->foreignId('odp_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kode', 60);
            $table->string('stasiun')->nullable();
            $table->decimal('odp_lat', 10, 7)->nullable();
            $table->decimal('odp_lng', 10, 7)->nullable();
            $table->boolean('planned')->default(false);
            // ODP plan yang dihapus sales dari daftar kunjungan tetap tercatat sebagai plan.
            $table->timestamp('removed_at')->nullable();
            $table->string('foto')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('jarak_m')->nullable();
            $table->timestamp('evidence_at')->nullable();
            $table->boolean('manual')->default(false);
            $table->timestamps();

            $table->unique(['attendance_id', 'kode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_odps');
    }
};
