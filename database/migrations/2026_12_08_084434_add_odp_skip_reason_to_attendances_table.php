<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alasan sales tidak mengunjungi ODP hari itu; pengganti evidence sebagai syarat clock-out.
        Schema::table('attendances', function (Blueprint $table) {
            $table->string('odp_skip_reason', 500)->nullable();
            $table->timestamp('odp_skip_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['odp_skip_reason', 'odp_skip_at']);
        });
    }
};
