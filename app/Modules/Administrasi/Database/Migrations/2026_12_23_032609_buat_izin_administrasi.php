<?php

use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin modul Administrasi, diberikan ke role admin dan TU. Aman dijalankan berulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $izin = collect(IzinAdministrasi::cases())
            ->map(fn (IzinAdministrasi $izin): Permission => Permission::findOrCreate($izin->value, 'web'));

        foreach ([Peran::Admin, Peran::TataUsaha] as $peran) {
            Role::findOrCreate($peran->value, 'web')->givePermissionTo($izin);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()
            ->whereIn('name', array_map(fn (IzinAdministrasi $izin): string => $izin->value, IzinAdministrasi::cases()))
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
