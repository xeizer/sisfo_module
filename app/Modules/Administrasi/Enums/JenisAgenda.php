<?php

namespace App\Modules\Administrasi\Enums;

/**
 * Jenis agenda Kalender Akademik. Hanya Libur yang mengurangi hari efektif.
 */
enum JenisAgenda: string
{
    case Libur = 'libur';
    case Ujian = 'ujian';
    case Kegiatan = 'kegiatan';

    public function label(): string
    {
        return match ($this) {
            self::Libur => 'Libur',
            self::Ujian => 'Ujian',
            self::Kegiatan => 'Kegiatan',
        };
    }

    /**
     * Kelas Tailwind untuk lencana agenda.
     */
    public function warna(): string
    {
        return match ($this) {
            self::Libur => 'bg-rose-100 text-rose-800',
            self::Ujian => 'bg-amber-100 text-amber-800',
            self::Kegiatan => 'bg-sky-100 text-sky-800',
        };
    }
}
