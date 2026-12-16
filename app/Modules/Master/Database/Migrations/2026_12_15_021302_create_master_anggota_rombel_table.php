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
        Schema::create('master_anggota_rombel', function (Blueprint $table) {
            $table->uuid('anggota_rombel_id')->primary();
            $table->uuid('rombongan_belajar_id');
            $table->foreign('rombongan_belajar_id')->references('rombongan_belajar_id')->on('master_rombel')->cascadeOnDelete();
            $table->uuid('peserta_didik_id');
            $table->foreign('peserta_didik_id')->references('peserta_didik_id')->on('master_siswa')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['rombongan_belajar_id', 'peserta_didik_id'], 'master_anggota_rombel_rombel_siswa_unique');
            $table->index('peserta_didik_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_anggota_rombel');
    }
};
