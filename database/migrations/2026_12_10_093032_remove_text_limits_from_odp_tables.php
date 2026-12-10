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
        // Isian teks dari Excel tidak dibatasi panjangnya. Kode ODP dan ODC tetap 60 karena menjadi kunci berindeks.
        // Indeks ID Pelanggan dilepas: pencariannya memakai LIKE '%...%' yang tidak memakai indeks.
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->dropIndex(['id_pelanggan']);
        });
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->mediumText('id_pelanggan')->nullable()->change();
            $table->mediumText('sn_ont')->nullable()->change();
            $table->mediumText('remark')->nullable()->change();
        });
        Schema::table('odps', function (Blueprint $table) {
            foreach (['status', 'kota', 'kecamatan', 'kelurahan', 'keterangan', 'link_maps'] as $column) {
                $table->mediumText($column)->nullable()->change();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odps', function (Blueprint $table) {
            foreach (['status' => 60, 'kota' => 100, 'kecamatan' => 100, 'kelurahan' => 100, 'keterangan' => 500, 'link_maps' => 500] as $column => $length) {
                $table->string($column, $length)->nullable()->change();
            }
        });
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->string('id_pelanggan', 60)->nullable()->change();
            $table->text('sn_ont')->nullable()->change();
            $table->string('remark', 500)->nullable()->change();
        });
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->index('id_pelanggan');
        });
    }
};
