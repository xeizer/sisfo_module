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
        Schema::create('master_semester', function (Blueprint $table) {
            $table->string('semester_id', 5)->primary();
            $table->string('tahun_ajaran', 9);
            $table->unsignedTinyInteger('semester');
            $table->boolean('aktif')->default(false)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_semester');
    }
};
