<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rumah yang dikunjungi sales di sekitar satu ODP. Nomor rumah (Rumah 1, 2, ...) mengikuti urutan id per ODP.
        Schema::create('odp_houses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_odp_id')->constrained()->cascadeOnDelete();
            $table->string('hasil', 10);
            $table->string('tolak', 20)->nullable();
            $table->string('alasan', 500)->nullable();
            $table->string('nama', 100)->nullable();
            $table->string('no_hp', 20)->nullable();
            $table->string('alamat', 500)->nullable();
            $table->string('catatan', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odp_houses');
    }
};
