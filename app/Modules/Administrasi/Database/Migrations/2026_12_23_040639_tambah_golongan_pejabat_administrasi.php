<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Golongan jabatan pejabat sekolah (urutan daftar hadir) dan tiga jabatan Waka bawaan tambahan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('administrasi_penanda_tangan', function (Blueprint $table) {
            $table->string('golongan', 20)->default('lainnya')->after('jabatan');
        });

        DB::table('administrasi_penanda_tangan')->where('kode', 'kepala-sekolah')->update(['golongan' => 'kepala-sekolah']);
        DB::table('administrasi_penanda_tangan')->where('kode', 'waka-kurikulum')->update(['golongan' => 'waka']);
        DB::table('administrasi_penanda_tangan')->where('kode', 'koordinator-piket')->update(['urutan' => 20]);

        $sekarang = now();
        foreach (['waka-kesiswaan' => ['Waka Kesiswaan', 3], 'waka-humas' => ['Waka Humas', 4], 'waka-sarpras' => ['Waka Sarpras', 5]] as $kode => [$jabatan, $urutan]) {
            DB::table('administrasi_penanda_tangan')->insertOrIgnore([
                'kode' => $kode, 'jabatan' => $jabatan, 'golongan' => 'waka', 'urutan' => $urutan,
                'created_at' => $sekarang, 'updated_at' => $sekarang,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('administrasi_penanda_tangan')->whereIn('kode', ['waka-kesiswaan', 'waka-humas', 'waka-sarpras'])->delete();
        DB::table('administrasi_penanda_tangan')->where('kode', 'koordinator-piket')->update(['urutan' => 3]);

        Schema::table('administrasi_penanda_tangan', function (Blueprint $table) {
            $table->dropColumn('golongan');
        });
    }
};
