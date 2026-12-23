<?php

namespace App\Modules\Administrasi\Enums;

/**
 * Formulir yang bisa dicetak dari Administrasi. Satu kasus = satu template di pdf/{value}.blade.php.
 */
enum DokumenCetak: string
{
    case AbsensiGuruMengajar = 'absensi-guru-mengajar';
    case BukuPiket = 'buku-piket';

    public function judul(): string
    {
        return match ($this) {
            self::AbsensiGuruMengajar => 'Absensi Guru Mengajar',
            self::BukuPiket => 'Buku Piket Sekolah',
        };
    }

    public function keterangan(): string
    {
        return match ($this) {
            self::AbsensiGuruMengajar => 'A4 mendatar · Senin–Jumat × jam 1–11 · Ditandatangani Waka Kurikulum',
            self::BukuPiket => 'A4 mendatar · Daftar rombel aktif · Ditandatangani Waka Kurikulum',
        };
    }

    /**
     * Kode jabatan penanda tangan yang dipakai dokumen ini (lihat tabel administrasi_penanda_tangan).
     *
     * @return list<string>
     */
    public function penandaTangan(): array
    {
        return ['waka-kurikulum', 'koordinator-piket'];
    }

    public function namaBerkas(): string
    {
        return $this->value.'.pdf';
    }
}
