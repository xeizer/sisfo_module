<?php

namespace App\Modules\Administrasi\Enums;

/**
 * Formulir yang bisa dicetak dari Administrasi. Satu kasus = satu template di pdf/{value}.blade.php.
 */
enum DokumenCetak: string
{
    case AbsensiGuruMengajar = 'absensi-guru-mengajar';
    case BukuPiket = 'buku-piket';
    case DaftarHadirGuru = 'daftar-hadir-guru';

    public function judul(): string
    {
        return match ($this) {
            self::AbsensiGuruMengajar => 'Absensi Guru Mengajar',
            self::BukuPiket => 'Buku Piket Sekolah',
            self::DaftarHadirGuru => 'Daftar Hadir Guru (bulanan)',
        };
    }

    public function keterangan(): string
    {
        return match ($this) {
            self::AbsensiGuruMengajar => 'A4 mendatar · Senin–Jumat × jam 1–11 · Ditandatangani Waka Kurikulum',
            self::BukuPiket => 'A4 mendatar · Daftar rombel aktif · Ditandatangani Waka Kurikulum',
            self::DaftarHadirGuru => 'A4 mendatar · Kolom = hari efektif · Ditandatangani Kepala Sekolah',
        };
    }

    /**
     * Kode jabatan penanda tangan yang dipakai dokumen ini (lihat tabel administrasi_penanda_tangan).
     *
     * @return list<string>
     */
    public function penandaTangan(): array
    {
        return match ($this) {
            self::DaftarHadirGuru => ['kepala-sekolah'],
            default => ['waka-kurikulum', 'koordinator-piket'],
        };
    }

    public function namaBerkas(): string
    {
        return $this->value.'.pdf';
    }
}
