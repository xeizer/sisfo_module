<?php

use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin kelola Kalender Akademik untuk admin, TU, dan Waka Kurikulum (yang juga mendapat akses Administrasi).
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $kelola = Permission::findOrCreate(IzinAdministrasi::KelolaKalender->value, 'web');
        $akses = Permission::findOrCreate(IzinAdministrasi::AksesAdministrasi->value, 'web');

        foreach ([Peran::Admin, Peran::TataUsaha] as $peran) {
            Role::findOrCreate($peran->value, 'web')->givePermissionTo($kelola);
        }
        Role::findOrCreate(Peran::WakaKurikulum->value, 'web')->givePermissionTo([$akses, $kelola]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', IzinAdministrasi::KelolaKalender->value)->where('guard_name', 'web')->delete();
        Role::query()->where('name', Peran::WakaKurikulum->value)->where('guard_name', 'web')->first()
            ?->revokePermissionTo(IzinAdministrasi::AksesAdministrasi->value);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
