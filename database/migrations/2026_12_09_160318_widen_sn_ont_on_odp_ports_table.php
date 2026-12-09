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
        // Satu port bisa berisi banyak SN ONT, jadi tidak lagi dibatasi 60 karakter.
        // Indeksnya dilepas: pencarian SN ONT memakai LIKE '%...%' yang tidak memakai indeks.
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->dropIndex(['sn_ont']);
        });
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->text('sn_ont')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->string('sn_ont', 60)->nullable()->change();
        });
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->index('sn_ont');
        });
    }
};
