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
            // Prospek: kapan sales menandai sudah di-follow up, dan catatannya (boleh kosong).
            $table->timestamp('followed_up_at')->nullable()->after('tanggal_kembali');
            $table->text('followup_note')->nullable()->after('followed_up_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odp_houses', function (Blueprint $table) {
            $table->dropColumn(['followed_up_at', 'followup_note']);
        });
    }
};
