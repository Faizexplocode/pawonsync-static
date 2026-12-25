<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Entity domain model v3.2 yang belum ada: BahanBaku, KomponenResep, KalkulasiBahan,
     * DetailKalkulasi (SUC-2, SUC-3) dan ItemChecklist (SUC-5).
     */
    public function up(): void
    {
        Schema::create('bahan_baku', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->string('nama', 150);
            $table->string('satuan', 20)->default('gram');
            $table->decimal('stok', 12, 2)->default(0);
        });

        Schema::create('komponen_resep', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained('menu_katering')->cascadeOnDelete();
            $table->foreignId('bahan_baku_id')->constrained('bahan_baku')->cascadeOnDelete();
            $table->decimal('jumlah_per_porsi', 10, 2);
        });

        Schema::create('kalkulasi_bahan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('pesanan_id')->nullable()->constrained('pesanan')->nullOnDelete();
            $table->date('tanggal');
            $table->integer('total_porsi');
            $table->timestamp('waktu')->useCurrent();
        });

        Schema::create('detail_kalkulasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kalkulasi_bahan_id')->constrained('kalkulasi_bahan')->cascadeOnDelete();
            $table->foreignId('bahan_baku_id')->constrained('bahan_baku')->cascadeOnDelete();
            $table->decimal('kebutuhan', 12, 2);
            $table->decimal('stok_tersedia', 12, 2);
        });

        Schema::create('item_checklist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packaging_checklist_id')->constrained('packaging_checklist')->cascadeOnDelete();
            $table->foreignId('item_pesanan_id')->constrained('item_pesanan')->cascadeOnDelete();
            $table->boolean('dicentang')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['bahan_baku', 'komponen_resep', 'kalkulasi_bahan', 'detail_kalkulasi', 'item_checklist'] as $tabel) {
                DB::statement('alter table public."'.$tabel.'" enable row level security');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('item_checklist');
        Schema::dropIfExists('detail_kalkulasi');
        Schema::dropIfExists('kalkulasi_bahan');
        Schema::dropIfExists('komponen_resep');
        Schema::dropIfExists('bahan_baku');
    }
};
