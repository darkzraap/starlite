<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('odp_houses', function (Blueprint $table) {
            // Prospek: tanggal sales berencana mendatangi rumah ini lagi.
            $table->date('tanggal_kembali')->nullable()->after('catatan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odp_houses', function (Blueprint $table) {
            $table->dropColumn('tanggal_kembali');
        });
    }
};
