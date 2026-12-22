<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Berita sekolah, dikelola di Admin dan ditampilkan Home.
 * Status dihitung dari terbit_pada: kosong = draf, masa depan = terjadwal, lewat = terbit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 200);
            $table->string('slug', 220)->unique();
            $table->string('ringkasan', 300)->nullable();
            $table->text('isi');
            $table->string('foto_sampul')->nullable();
            $table->timestamp('terbit_pada')->nullable()->index();
            $table->foreignId('penulis_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_berita');
    }
};
