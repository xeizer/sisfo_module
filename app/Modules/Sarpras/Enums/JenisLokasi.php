<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Jenis lokasi penyimpanan barang.
 */
enum JenisLokasi: string
{
    case Lab = 'lab';
    case Kelas = 'kelas';
    case Kantor = 'kantor';
    case Gudang = 'gudang';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Lab => 'Lab/Bengkel',
            self::Kelas => 'Ruang kelas',
            self::Kantor => 'Kantor',
            self::Gudang => 'Gudang',
            self::Lainnya => 'Lainnya',
        };
    }
}
