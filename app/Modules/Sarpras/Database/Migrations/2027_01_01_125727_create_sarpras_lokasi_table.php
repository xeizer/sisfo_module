<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lokasi penyimpanan barang (lab, ruang kelas, kantor, gudang). Lab boleh ditautkan ke kelompok jurusan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_lokasi', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->unique();
            $table->string('jenis', 20)->default('lainnya')->index();
            $table->string('kelompok_jurusan', 20)->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_lokasi');
    }
};
