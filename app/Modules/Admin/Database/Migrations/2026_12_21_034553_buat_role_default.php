<?php

use App\Modules\Admin\Enums\Peran;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role sistem bawaan sekolah, tanpa izin. Izinnya diatur super-admin di halaman Hak Akses
 * setelah modul terkait tersedia. Role admin sudah dibuat migration sebelumnya; izinnya tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Peran::cases() as $peran) {
            Role::findOrCreate($peran->value, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', array_map(
                fn (Peran $peran): string => $peran->value,
                array_filter(Peran::cases(), fn (Peran $peran): bool => $peran !== Peran::Admin),
            ))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
