<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengumuman sekolah, dikelola di Admin dan ditampilkan Home.
 * Status dihitung dari terbit_pada dan berakhir_pada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_pengumuman', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 200);
            $table->string('slug', 220)->unique();
            $table->text('isi');
            $table->string('lampiran')->nullable();
            $table->boolean('penting')->default(false);
            $table->timestamp('terbit_pada')->nullable()->index();
            $table->timestamp('berakhir_pada')->nullable();
            $table->foreignId('penulis_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_pengumuman');
    }
};
