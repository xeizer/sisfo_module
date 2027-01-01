<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unit fisik barang. Pencatatan per unit: satu baris per unit (jumlah 1); kolektif: satu baris berisi seluruh jumlah.
 * Kode inventaris (mis. SMK7-2026-0001) dibuat sistem, unik, dan tidak pernah dipakai ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_unit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barang_id')->constrained('sarpras_barang')->cascadeOnDelete();
            $table->string('kode_inventaris', 30)->unique();
            $table->unsignedInteger('nomor_register')->nullable();
            $table->unsignedInteger('jumlah')->default(1);
            $table->foreignId('lokasi_id')->nullable()->constrained('sarpras_lokasi')->restrictOnDelete();
            $table->string('kondisi', 20)->default('baik')->index();
            $table->string('status', 20)->default('aktif')->index();
            $table->string('nomor_seri', 100)->nullable();
            $table->string('keterangan', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_unit');
    }
};
