<?php

namespace App\Modules\Sarpras\Services;

use App\Models\Pengaturan;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Pembuat kode inventaris (PREFIKS-TAHUN-NOMOR, mis. SMK7-2026-0001) dan nomor register per kode barang.
 * Nomor diambil dari tabel sarpras_penomoran yang dikunci per baris, sehingga tidak kembar walau disimpan bersamaan
 * dan tidak dipakai ulang walau unitnya dihapus. Wajib dipanggil di dalam transaksi database.
 */
class PembuatKodeInventaris
{
    public const string KUNCI_PREFIKS = 'sarpras.prefiks_kode';

    public const string KUNCI_KODE_LOKASI = 'sarpras.kode_lokasi';

    public const string PREFIKS_BAWAAN = 'SMK7';

    public function prefiks(): string
    {
        return Pengaturan::ambil(self::KUNCI_PREFIKS) ?? self::PREFIKS_BAWAAN;
    }

    /**
     * Ambil sejumlah kode inventaris berurutan untuk tahun perolehan tertentu.
     *
     * @return list<string>
     */
    public function kodeInventaris(int $tahun, int $banyak): array
    {
        $awal = $this->ambilNomor('inventaris:'.$tahun, $banyak);
        $prefiks = $this->prefiks();

        return array_map(fn (int $nomor): string => sprintf('%s-%d-%04d', $prefiks, $tahun, $nomor), range($awal, $awal + $banyak - 1));
    }

    /**
     * Ambil sejumlah nomor register berurutan untuk satu kode barang daerah.
     *
     * @return list<int>
     */
    public function nomorRegister(string $kodeBarang, int $banyak): array
    {
        $awal = $this->ambilNomor('register:'.$kodeBarang, $banyak);

        return range($awal, $awal + $banyak - 1);
    }

    /**
     * Naikkan penghitung kunci sebanyak $banyak dan kembalikan nomor pertama yang didapat.
     */
    private function ambilNomor(string $kunci, int $banyak): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Penomoran inventaris harus dijalankan di dalam transaksi.');
        }

        DB::table('sarpras_penomoran')->insertOrIgnore(['kunci' => $kunci, 'nomor_terakhir' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $terakhir = (int) DB::table('sarpras_penomoran')->where('kunci', $kunci)->lockForUpdate()->value('nomor_terakhir');

        DB::table('sarpras_penomoran')->where('kunci', $kunci)->update(['nomor_terakhir' => $terakhir + $banyak, 'updated_at' => now()]);

        return $terakhir + 1;
    }
}
