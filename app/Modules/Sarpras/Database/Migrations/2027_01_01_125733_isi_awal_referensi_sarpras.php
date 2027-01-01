<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Isi awal kategori dan lokasi Sarpras (sekali saja; selanjutnya dikelola di halaman Kategori & Lokasi).
 * Kategori jurusan diambil dari kelompok jurusan Master; lokasi dari nama ruang rombel Dapodik
 * ditambah ruang kantor umum. Nama yang sudah ada dilewati, jadi aman dijalankan berulang.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array KATEGORI_UMUM = [
        'Elektronik', 'Komputer & TIK', 'ATK', 'Perpustakaan', 'Mebel', 'Alat Praktik', 'Olahraga',
        'Kesehatan/UKS', 'Kebersihan', 'Keamanan', 'Kesenian', 'Kendaraan',
    ];

    /** @var array<string, string> nama lokasi => jenis */
    private const array LOKASI_UMUM = [
        'Ruang TU' => 'kantor',
        'Ruang Instruktur' => 'kantor',
        'Ruang Guru' => 'kantor',
        'Ruang Kepala Sekolah' => 'kantor',
        'Ruang BK' => 'kantor',
        'Perpustakaan' => 'lainnya',
        'UKS' => 'lainnya',
        'Aula' => 'lainnya',
        'Gudang' => 'gudang',
    ];

    public function up(): void
    {
        $sekarang = now();
        $urutan = 0;

        $kelompokJurusan = Schema::hasTable('master_jurusan')
            ? DB::table('master_jurusan')->whereNotNull('kelompok')->where('kelompok', '!=', '')->distinct()->orderBy('kelompok')->pluck('kelompok')->all()
            : [];

        $kategori = [];
        foreach (self::KATEGORI_UMUM as $nama) {
            $kategori[] = ['nama' => $nama, 'kelompok_jurusan' => null, 'urutan' => ++$urutan];
        }
        foreach ($kelompokJurusan as $kelompok) {
            $kategori[] = ['nama' => mb_substr(trim($kelompok), 0, 60), 'kelompok_jurusan' => mb_substr(trim($kelompok), 0, 20), 'urutan' => ++$urutan];
        }
        $this->sisipkanYangBelumAda('sarpras_kategori', $kategori, $sekarang);

        $ruangRombel = Schema::hasTable('master_rombel')
            ? DB::table('master_rombel')->whereNotNull('ruang')->distinct()->pluck('ruang')->all()
            : [];

        $lokasi = [];
        foreach ($ruangRombel as $ruang) {
            $nama = mb_substr(preg_replace('/\s+/', ' ', trim((string) $ruang)), 0, 100);
            if ($nama !== '') {
                $lokasi[] = ['nama' => $nama, 'jenis' => str_starts_with(mb_strtolower($nama), 'lab') ? 'lab' : 'kelas'];
            }
        }
        foreach (self::LOKASI_UMUM as $nama => $jenis) {
            $lokasi[] = ['nama' => $nama, 'jenis' => $jenis];
        }
        $this->sisipkanYangBelumAda('sarpras_lokasi', $lokasi, $sekarang);
    }

    public function down(): void
    {
        // Isi awal tidak dihapus: bisa jadi sudah dipakai barang.
    }

    /**
     * Sisipkan baris yang namanya belum ada (tanpa membedakan huruf besar/kecil).
     *
     * @param  list<array<string, mixed>>  $baris
     */
    private function sisipkanYangBelumAda(string $tabel, array $baris, DateTimeInterface $sekarang): void
    {
        $sudahAda = array_map('mb_strtolower', DB::table($tabel)->pluck('nama')->all());

        foreach ($baris as $satu) {
            $kunci = mb_strtolower($satu['nama']);
            if (in_array($kunci, $sudahAda, true)) {
                continue;
            }
            $sudahAda[] = $kunci;
            DB::table($tabel)->insert([...$satu, 'created_at' => $sekarang, 'updated_at' => $sekarang]);
        }
    }
};
