<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode guru: kolom lokal (diisi di Admin), tidak ditimpa sinkron Dapodik.
 * Keunikan hanya di antara GTK aktif, jadi dicek di aplikasi, bukan unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('master_gtk', function (Blueprint $table) {
            $table->string('kode_guru', 20)->nullable()->after('nip')->index();
        });
    }

    public function down(): void
    {
        Schema::table('master_gtk', function (Blueprint $table) {
            $table->dropIndex(['kode_guru']);
            $table->dropColumn('kode_guru');
        });
    }
};
