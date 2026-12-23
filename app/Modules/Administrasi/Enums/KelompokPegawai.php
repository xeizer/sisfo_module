<?php

namespace App\Modules\Administrasi\Enums;

/**
 * Kelompok pegawai di Daftar Hadir Guru, dari status kepegawaian GTK (Dapodik).
 */
enum KelompokPegawai: string
{
    case Pns = 'pns';
    case Pppk = 'pppk';
    case TidakTetap = 'tidak-tetap';

    public function label(): string
    {
        return match ($this) {
            self::Pns => 'PNS',
            self::Pppk => 'PPPK + PPPK Paruh Waktu',
            self::TidakTetap => 'Tidak Tetap (honor)',
        };
    }

    /**
     * Judul di PDF: "DAFTAR HADIR {judul} SMKN 7 PONTIANAK".
     */
    public function judul(): string
    {
        return match ($this) {
            self::Pns => 'GURU PNS',
            self::Pppk => 'GURU DAN STAF TU PPPK',
            self::TidakTetap => 'GURU DAN STAF TU TIDAK TETAP',
        };
    }

    public static function dariStatus(?string $statusKepegawaian): self
    {
        $status = strtoupper(trim((string) $statusKepegawaian));

        return match (true) {
            $status === 'PNS' => self::Pns,
            str_starts_with($status, 'PPPK') => self::Pppk,
            default => self::TidakTetap,
        };
    }
}
