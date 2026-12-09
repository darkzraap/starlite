<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // aktual_ditolak: jumlah rumah ditolak, dihitung dari data rumah seperti aktual_wo dan aktual_hc.
        // late_out_*: clock-out yang baru dikirim di hari berikutnya, dengan alasannya.
        Schema::table('attendances', function (Blueprint $table) {
            $table->unsignedSmallInteger('aktual_ditolak')->nullable();
            $table->string('late_out_reason', 500)->nullable();
            $table->timestamp('late_out_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['aktual_ditolak', 'late_out_reason', 'late_out_at']);
        });
    }
};
