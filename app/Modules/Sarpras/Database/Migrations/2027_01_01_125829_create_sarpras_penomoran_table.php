<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penghitung nomor terakhir per kunci (mis. "inventaris:2026", "register:1.3.2.06.01.01.048").
 * Dikunci per baris saat membuat kode, sehingga nomor tidak kembar dan tidak dipakai ulang walau unit dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_penomoran', function (Blueprint $table) {
            $table->id();
            $table->string('kunci', 60)->unique();
            $table->unsignedInteger('nomor_terakhir')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_penomoran');
    }
};
