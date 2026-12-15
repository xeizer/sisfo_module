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
        Schema::create('master_gtk', function (Blueprint $table) {
            $table->uuid('ptk_id')->primary();
            $table->uuid('ptk_terdaftar_id')->nullable();
            $table->string('nama');
            $table->string('gelar_depan', 50)->nullable();
            $table->string('gelar_belakang', 100)->nullable();
            $table->string('nik', 16)->nullable();
            $table->string('nip', 18)->nullable()->index();
            $table->string('nuptk', 16)->nullable();
            $table->char('jenis_kelamin', 1)->nullable();
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('agama', 30)->nullable();
            $table->string('jenis_ptk', 50)->nullable();
            $table->string('jabatan_ptk', 100)->nullable();
            $table->string('status_kepegawaian', 50)->nullable();
            $table->string('pangkat_golongan', 10)->nullable();
            $table->string('pendidikan_terakhir', 50)->nullable();
            $table->string('bidang_studi_terakhir', 100)->nullable();
            $table->boolean('ptk_induk')->default(false);
            $table->date('tanggal_surat_tugas')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('email_alternatif')->nullable();
            $table->string('no_hp', 20)->nullable();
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
        Schema::dropIfExists('master_gtk');
    }
};
