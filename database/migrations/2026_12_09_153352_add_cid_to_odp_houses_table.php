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
            // WO dan HC: Customer ID pelanggan yang didapat di rumah ini.
            $table->string('cid', 50)->nullable()->after('tolak');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odp_houses', function (Blueprint $table) {
            $table->dropColumn('cid');
        });
    }
};
