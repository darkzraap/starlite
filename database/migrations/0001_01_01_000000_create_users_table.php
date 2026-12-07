<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sheet USERS. Role disimpan lewat Spatie (tabel model_has_roles), bukan kolom.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // ID_User dari spreadsheet (USR-xxxx). Kunci pencocokan saat impor ulang.
            $table->string('legacy_id', 40)->nullable()->unique();
            $table->string('username', 60)->unique();
            $table->string('name');
            $table->string('password');
            $table->string('status', 40)->nullable();
            $table->string('provinsi', 100)->nullable();
            $table->string('stasiun')->nullable();
            // Bisa berisi lebih dari satu nama, mis. "Arya / David".
            $table->string('pic')->nullable();
            $table->date('tanggal_masuk')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('sessions');
    }
};
