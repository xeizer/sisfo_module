<?php

namespace App\Modules\Administrasi\Enums;

/**
 * Golongan jabatan pejabat sekolah, dipakai untuk mengurutkan nama di daftar hadir
 * (Kepala Sekolah → Waka → Kajur → lainnya).
 */
enum GolonganJabatan: string
{
    case KepalaSekolah = 'kepala-sekolah';
    case Waka = 'waka';
    case Kajur = 'kajur';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::KepalaSekolah => 'Kepala Sekolah',
            self::Waka => 'Waka',
            self::Kajur => 'Kajur',
            self::Lainnya => 'Lainnya',
        };
    }

    /**
     * Peringkat urutan (kecil = lebih atas). Lainnya tidak memengaruhi urutan.
     */
    public function peringkat(): ?int
    {
        return match ($this) {
            self::KepalaSekolah => 1,
            self::Waka => 2,
            self::Kajur => 3,
            self::Lainnya => null,
        };
    }
}
