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
        Schema::create('master_sekolah', function (Blueprint $table) {
            $table->uuid('sekolah_id')->primary();
            $table->string('npsn', 8)->unique();
            $table->string('nss', 20)->nullable();
            $table->string('nama');
            $table->string('bentuk_pendidikan', 50)->nullable();
            $table->string('status_sekolah', 20)->nullable();
            $table->string('alamat_jalan')->nullable();
            $table->string('rt', 5)->nullable();
            $table->string('rw', 5)->nullable();
            $table->string('dusun', 100)->nullable();
            $table->string('desa_kelurahan', 100)->nullable();
            $table->string('kecamatan', 100)->nullable();
            $table->string('kabupaten_kota', 100)->nullable();
            $table->string('provinsi', 100)->nullable();
            $table->string('kode_wilayah', 10)->nullable();
            $table->string('kode_pos', 10)->nullable();
            $table->string('nomor_telepon', 20)->nullable();
            $table->string('nomor_fax', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('lintang', 30)->nullable();
            $table->string('bujur', 30)->nullable();
            $table->timestamp('terakhir_sync_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_sekolah');
    }
};
