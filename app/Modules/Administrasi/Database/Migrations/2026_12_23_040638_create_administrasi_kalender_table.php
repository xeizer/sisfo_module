<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kalender Akademik: agenda libur, ujian, dan kegiatan dengan rentang tanggal.
 * Hanya agenda libur yang mengurangi hari efektif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrasi_kalender', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 150);
            $table->string('jenis', 20);
            $table->date('mulai');
            $table->date('selesai');
            $table->string('keterangan', 300)->nullable();
            $table->timestamps();

            $table->index(['jenis', 'mulai', 'selesai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrasi_kalender');
    }
};
