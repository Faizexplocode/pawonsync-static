<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BUC-6: "simpan rating, ulasan, foto, dan pengaturan nama".
     */
    public function up(): void
    {
        Schema::table('ulasan', function (Blueprint $table) {
            $table->string('pilihan', 255)->nullable()->after('komentar');
            $table->string('foto_url', 2048)->nullable()->after('pilihan');
            $table->boolean('tampilkan_nama')->default(true)->after('foto_url');
        });
    }

    public function down(): void
    {
        Schema::table('ulasan', function (Blueprint $table) {
            $table->dropColumn(['pilihan', 'foto_url', 'tampilkan_nama']);
        });
    }
};
