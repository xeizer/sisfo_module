<?php

namespace App\Modules\Administrasi\Enums;

/**
 * Daftar izin (permission spatie) milik modul Administrasi.
 * Dibuat di database lewat migration modul Administrasi; label tampil di halaman Hak Akses.
 */
enum IzinAdministrasi: string
{
    case AksesAdministrasi = 'administrasi.akses';
    case Cetak = 'administrasi.cetak';
    case KelolaPengaturan = 'administrasi.pengaturan.kelola';

    public function label(): string
    {
        return match ($this) {
            self::AksesAdministrasi => 'Masuk ke Administrasi',
            self::Cetak => 'Cetak dokumen administrasi',
            self::KelolaPengaturan => 'Kelola kop surat dan penanda tangan',
        };
    }

    public function keterangan(): string
    {
        return match ($this) {
            self::AksesAdministrasi => 'Wajib untuk membuka administrasi.*. Tanpa izin ini, izin Administrasi lain tidak bisa dipakai.',
            self::Cetak => 'Mencetak formulir (absensi guru mengajar, buku piket) dengan kop dan penanda tangan sekolah.',
            self::KelolaPengaturan => 'Mengubah kop surat, memilih pejabat penanda tangan, dan mengunggah scan tanda tangan.',
        };
    }

    /**
     * Izin yang berisiko tinggi bila diberikan ke orang yang salah.
     */
    public function sensitif(): bool
    {
        return $this === self::KelolaPengaturan;
    }
}
