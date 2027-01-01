<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Status unit: aktif dipakai/disimpan, atau dihapuskan (tidak dipakai lagi, tetapi datanya tetap disimpan).
 */
enum StatusUnit: string
{
    case Aktif = 'aktif';
    case Dihapuskan = 'dihapuskan';

    public function label(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Dihapuskan => 'Dihapuskan',
        };
    }
}
