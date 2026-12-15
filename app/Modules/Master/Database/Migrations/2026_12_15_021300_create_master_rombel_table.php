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
        Schema::create('master_rombel', function (Blueprint $table) {
            $table->uuid('rombongan_belajar_id')->primary();
            $table->string('semester_id', 5);
            $table->foreign('semester_id')->references('semester_id')->on('master_semester')->restrictOnDelete();
            $table->string('nama', 50);
            $table->string('jenis_rombel', 5);
            $table->string('jenis_rombel_str', 50)->nullable();
            $table->unsignedTinyInteger('tingkat')->nullable();
            $table->string('jurusan_id', 10)->nullable();
            $table->foreign('jurusan_id')->references('jurusan_id')->on('master_jurusan')->nullOnDelete();
            $table->string('kurikulum', 100)->nullable();
            $table->string('ruang', 100)->nullable();
            $table->uuid('ptk_id')->nullable();
            $table->foreign('ptk_id')->references('ptk_id')->on('master_gtk')->nullOnDelete();
            $table->string('nama_ekskul', 100)->nullable();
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
        Schema::dropIfExists('master_rombel');
    }
};
