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
        Schema::create('master_siswa', function (Blueprint $table) {
            $table->uuid('peserta_didik_id')->primary();
            $table->uuid('registrasi_id')->nullable();
            $table->string('nik', 16)->nullable();
            $table->string('nisn', 10)->nullable()->index();
            $table->string('nipd', 20)->nullable();
            $table->string('nama');
            $table->char('jenis_kelamin', 1)->nullable();
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('agama', 30)->nullable();
            $table->date('tanggal_masuk_sekolah')->nullable();
            $table->string('jenis_pendaftaran', 50)->nullable();
            $table->string('sekolah_asal')->nullable();
            $table->string('alamat_jalan')->nullable();
            $table->string('nomor_telepon_rumah', 20)->nullable();
            $table->string('nomor_telepon_seluler', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('nama_ayah')->nullable();
            $table->string('pekerjaan_ayah', 100)->nullable();
            $table->string('nama_ibu')->nullable();
            $table->string('pekerjaan_ibu', 100)->nullable();
            $table->string('nama_wali')->nullable();
            $table->string('pekerjaan_wali', 100)->nullable();
            $table->unsignedTinyInteger('anak_keberapa')->nullable();
            $table->unsignedSmallInteger('tinggi_badan')->nullable();
            $table->unsignedSmallInteger('berat_badan')->nullable();
            $table->string('kebutuhan_khusus', 50)->nullable();
            $table->boolean('aktif')->default(true)->index();
            $table->timestamp('terakhir_sync_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_siswa');
    }
};
