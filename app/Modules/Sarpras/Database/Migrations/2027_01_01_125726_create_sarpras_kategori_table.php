<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori barang Sarpras. Satu barang boleh punya beberapa kategori; kategori bertanda tampil_beranda
 * jumlah unitnya tampil di halaman depan sekolah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_kategori', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 60)->unique();
            $table->string('kelompok_jurusan', 20)->nullable();
            $table->boolean('tampil_beranda')->default(false);
            $table->boolean('aktif')->default(true);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_kategori');
    }
};
