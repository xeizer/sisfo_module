<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Daftar izin (permission spatie) milik modul Sarpras.
 * Dibuat di database lewat migration modul Sarpras; label tampil di halaman Hak Akses.
 */
enum IzinSarpras: string
{
    case AksesSarpras = 'sarpras.akses';
    case KelolaBarang = 'sarpras.barang.kelola';
    case Impor = 'sarpras.impor';
    case KelolaReferensi = 'sarpras.referensi.kelola';

    public function label(): string
    {
        return match ($this) {
            self::AksesSarpras => 'Masuk ke Sarpras',
            self::KelolaBarang => 'Kelola barang inventaris',
            self::Impor => 'Impor barang dari Excel',
            self::KelolaReferensi => 'Kelola kategori, lokasi, dan pengaturan Sarpras',
        };
    }

    public function keterangan(): string
    {
        return match ($this) {
            self::AksesSarpras => 'Wajib untuk membuka sarpras.*. Melihat daftar barang, unit, kategori, dan lokasi.',
            self::KelolaBarang => 'Menambah dan mengubah barang, memindahkan unit, mengubah kondisi, dan menandai unit dihapuskan.',
            self::Impor => 'Mengunggah rekap Excel (format Rekap Belanja Modal BOS) dan memasukkannya sebagai barang baru.',
            self::KelolaReferensi => 'Menambah dan mengubah kategori serta lokasi, memilih kategori yang tampil di beranda, dan mengubah prefiks kode inventaris.',
        };
    }

    /**
     * Izin yang berisiko tinggi bila diberikan ke orang yang salah.
     */
    public function sensitif(): bool
    {
        return $this === self::KelolaReferensi;
    }
}
