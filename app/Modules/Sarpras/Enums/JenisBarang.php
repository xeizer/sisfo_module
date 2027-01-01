<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Jenis barang: modal (aset tetap, punya kondisi) atau habis pakai (stok, selalu kolektif).
 */
enum JenisBarang: string
{
    case Modal = 'modal';
    case HabisPakai = 'habis_pakai';

    public function label(): string
    {
        return match ($this) {
            self::Modal => 'Modal',
            self::HabisPakai => 'Habis Pakai',
        };
    }
}
