<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin mengelola profil sekolah (isi halaman publik), diberikan ke role admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $izin = Permission::findOrCreate(IzinAdmin::KelolaProfil->value, 'web');
        Role::findOrCreate(Peran::Admin->value, 'web')->givePermissionTo($izin);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', IzinAdmin::KelolaProfil->value)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
