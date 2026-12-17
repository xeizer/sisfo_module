<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;

/**
 * Hak akses pengelolaan akun pengguna.
 * Super-admin lolos semua pengecekan lewat Gate::before di AppServiceProvider.
 */
class UserPolicy
{
    /**
     * Boleh membuka daftar pengguna.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(IzinAdmin::LihatPengguna->value);
    }

    /**
     * Boleh membuat akun GTK/siswa dari data Master.
     */
    public function create(User $user): bool
    {
        return $user->can(IzinAdmin::BuatAkun->value);
    }

    /**
     * Boleh mengubah akun: aktif/nonaktif dan reset password.
     * Tidak untuk akun sendiri, super-admin, atau sesama admin.
     */
    public function kelola(User $user, User $target): bool
    {
        if ($target->isSuperAdmin() || $target->is($user) || $target->hasRole(Peran::Admin->value)) {
            return false;
        }

        return $user->can(IzinAdmin::KelolaPengguna->value);
    }

    /**
     * Menjadikan atau mencabut status admin: hanya super-admin (lewat Gate::before).
     */
    public function aturAdmin(User $user, User $target): bool
    {
        return false;
    }
}
