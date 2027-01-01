<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Kondisi unit barang, mengikuti istilah inventaris barang milik daerah (B, RR, RB).
 */
enum KondisiBarang: string
{
    case Baik = 'baik';
    case RusakRingan = 'rusak_ringan';
    case RusakBerat = 'rusak_berat';

    public function label(): string
    {
        return match ($this) {
            self::Baik => 'Baik',
            self::RusakRingan => 'Rusak Ringan',
            self::RusakBerat => 'Rusak Berat',
        };
    }

    /**
     * Kelas warna lencana (Tailwind).
     */
    public function warna(): string
    {
        return match ($this) {
            self::Baik => 'bg-emerald-100 text-emerald-700',
            self::RusakRingan => 'bg-amber-100 text-amber-800',
            self::RusakBerat => 'bg-rose-100 text-rose-700',
        };
    }
}
