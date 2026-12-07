<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odps', function (Blueprint $table) {
            $table->id();
            // Stasiun yang masih punya ODP tidak boleh terhapus.
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->string('kode', 60)->unique();
            $table->string('odc', 60)->index();
            $table->string('status', 60)->nullable();
            $table->string('kota', 100)->nullable();
            $table->string('kecamatan', 100)->nullable();
            $table->string('kelurahan', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('keterangan', 500)->nullable();
            $table->string('link_maps', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('odp_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odp_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('port');
            $table->string('status', 20)->index();
            $table->string('id_pelanggan', 60)->nullable()->index();
            $table->string('sn_ont', 60)->nullable()->index();
            $table->string('remark', 500)->nullable();
            $table->timestamps();

            $table->unique(['odp_id', 'port']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odp_ports');
        Schema::dropIfExists('odps');
    }
};
