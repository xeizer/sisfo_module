<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Sumber dana pengadaan barang.
 */
enum SumberDana: string
{
    case BosReguler = 'bos_reguler';
    case BosKinerja = 'bos_kinerja';
    case Apbd = 'apbd';
    case Dak = 'dak';
    case Komite = 'komite';
    case Hibah = 'hibah';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::BosReguler => 'BOS Reguler',
            self::BosKinerja => 'BOS Kinerja',
            self::Apbd => 'APBD',
            self::Dak => 'DAK',
            self::Komite => 'Komite',
            self::Hibah => 'Hibah',
            self::Lainnya => 'Lainnya',
        };
    }

    /**
     * Cocokkan teks bebas dari Excel ("Bos Reguler", "BOS-REGULER", "apbd") ke sumber dana; null bila tidak dikenal.
     */
    public static function dariTeks(?string $teks): ?self
    {
        $kunci = preg_replace('/[^a-z]/', '', strtolower((string) $teks));

        if ($kunci === '') {
            return null;
        }

        foreach (self::cases() as $sumber) {
            if (preg_replace('/[^a-z]/', '', strtolower($sumber->label())) === $kunci) {
                return $sumber;
            }
        }

        return $kunci === 'bos' ? self::BosReguler : null;
    }
}
