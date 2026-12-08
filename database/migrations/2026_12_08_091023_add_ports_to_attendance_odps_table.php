<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Salinan status tiap port ODP saat evidence dikirim, supaya riwayatnya tidak ikut berubah saat ODP Track diperbarui.
        Schema::table('attendance_odps', function (Blueprint $table) {
            $table->json('ports')->nullable()->after('manual');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_odps', function (Blueprint $table) {
            $table->dropColumn('ports');
        });
    }
};
