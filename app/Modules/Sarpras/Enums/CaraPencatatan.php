<?php

namespace App\Modules\Sarpras\Enums;

/**
 * Cara pencatatan unit: per unit (tiap unit punya kode sendiri) atau kolektif (satu kode untuk seluruh jumlah).
 */
enum CaraPencatatan: string
{
    case PerUnit = 'per_unit';
    case Kolektif = 'kolektif';

    public function label(): string
    {
        return match ($this) {
            self::PerUnit => 'Per unit',
            self::Kolektif => 'Kolektif',
        };
    }
}
