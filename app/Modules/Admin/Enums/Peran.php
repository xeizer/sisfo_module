<?php

namespace App\Modules\Admin\Enums;

/**
 * Role (spatie) yang dikelola modul Admin.
 * Super-admin bukan role: ditandai lewat kolom users.super_admin_slot.
 */
enum Peran: string
{
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
        };
    }
}
