<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penghubung barang ↔ kategori. Kategori yang masih dipakai tidak bisa dihapus (restrict).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_barang_kategori', function (Blueprint $table) {
            $table->foreignId('barang_id')->constrained('sarpras_barang')->cascadeOnDelete();
            $table->foreignId('kategori_id')->constrained('sarpras_kategori')->restrictOnDelete();

            $table->primary(['barang_id', 'kategori_id']);
            $table->index('kategori_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_barang_kategori');
    }
};
