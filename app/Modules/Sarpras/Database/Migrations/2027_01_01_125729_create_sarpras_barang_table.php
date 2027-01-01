<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barang Sarpras: satu baris = satu pengadaan, mengikuti kolom Rekap Belanja Modal (BOS).
 * Harga disimpan dalam rupiah bulat. Unit fisiknya ada di sarpras_unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_barang', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_bast', 100)->nullable();
            $table->date('tanggal_perolehan')->index();
            $table->string('penyedia', 150)->nullable();
            $table->string('sumber_dana', 20);
            $table->string('kode_barang', 40)->nullable()->index();
            $table->string('nama_barang', 200);
            $table->string('nama_spesifik', 200)->nullable();
            $table->text('spesifikasi')->nullable();
            $table->string('merk', 100)->nullable();
            $table->string('warna', 50)->nullable();
            $table->string('bahan', 50)->nullable();
            $table->unsignedBigInteger('harga_satuan');
            $table->unsignedInteger('jumlah');
            $table->string('satuan', 30);
            $table->string('jenis', 20)->index();
            $table->string('pencatatan', 20);
            $table->string('keterangan', 300)->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('nomor_bast');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_barang');
    }
};
