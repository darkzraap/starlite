<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Posisi GPS sales saat rumah dicatat, untuk titik Rumah di peta plan vs aktual. Rumah lama tanpa posisi tetap boleh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odp_houses', function (Blueprint $table) {
            $table->decimal('lat', 10, 7)->nullable()->after('catatan');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
            $table->unsignedInteger('akurasi_m')->nullable()->after('lng');
            $table->unsignedInteger('jarak_m')->nullable()->after('akurasi_m');
        });
    }

    public function down(): void
    {
        Schema::table('odp_houses', function (Blueprint $table) {
            $table->dropColumn(['lat', 'lng', 'akurasi_m', 'jarak_m']);
        });
    }
};
