<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom akun: username login, penghubung ke data Master,
     * slot super-admin tunggal, dan status akun. Email boleh kosong (siswa).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username', 100)->nullable()->unique()->after('name');
            $table->uuid('ptk_id')->nullable()->unique()->after('username');
            $table->foreign('ptk_id')->references('ptk_id')->on('master_gtk')->nullOnDelete();
            $table->uuid('peserta_didik_id')->nullable()->unique()->after('ptk_id');
            $table->foreign('peserta_didik_id')->references('peserta_didik_id')->on('master_siswa')->nullOnDelete();
            $table->unsignedTinyInteger('super_admin_slot')->nullable()->unique();
            $table->boolean('wajib_ganti_password')->default(false);
            $table->boolean('aktif')->default(true);
            $table->timestamp('terakhir_login_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['ptk_id']);
            $table->dropForeign(['peserta_didik_id']);
            $table->dropUnique(['username']);
            $table->dropUnique(['ptk_id']);
            $table->dropUnique(['peserta_didik_id']);
            $table->dropUnique(['super_admin_slot']);
            $table->dropColumn([
                'username', 'ptk_id', 'peserta_didik_id', 'super_admin_slot',
                'wajib_ganti_password', 'aktif', 'terakhir_login_at',
            ]);
            $table->string('email')->nullable(false)->change();
        });
    }
};
