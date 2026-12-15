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
        Schema::create('master_koneksi_dapodik', function (Blueprint $table) {
            $table->id();
            $table->string('alamat_ip', 45);
            $table->unsignedSmallInteger('port')->default(5774);
            $table->string('npsn', 8);
            $table->text('token');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_koneksi_dapodik');
    }
};
