<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pejabat penanda tangan dokumen Administrasi: jabatan → GTK (Master), plus scan tanda tangan opsional (disk privat).
 * Diisi tiga jabatan bawaan yang dipakai formulir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrasi_penanda_tangan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('jabatan', 100);
            $table->uuid('ptk_id')->nullable();
            $table->string('ttd_scan')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();

            $table->foreign('ptk_id')->references('ptk_id')->on('master_gtk')->nullOnDelete();
        });

        $sekarang = now();
        DB::table('administrasi_penanda_tangan')->insert([
            ['kode' => 'kepala-sekolah', 'jabatan' => 'Kepala Sekolah', 'urutan' => 1, 'created_at' => $sekarang, 'updated_at' => $sekarang],
            ['kode' => 'waka-kurikulum', 'jabatan' => 'Waka Kurikulum', 'urutan' => 2, 'created_at' => $sekarang, 'updated_at' => $sekarang],
            ['kode' => 'koordinator-piket', 'jabatan' => 'Koordinator Piket', 'urutan' => 3, 'created_at' => $sekarang, 'updated_at' => $sekarang],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('administrasi_penanda_tangan');
    }
};
