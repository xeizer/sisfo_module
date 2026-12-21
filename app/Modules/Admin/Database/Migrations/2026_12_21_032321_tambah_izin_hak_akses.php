<?php

use App\Modules\Admin\Enums\IzinAdmin;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin mengelola hak akses (role, izin role, anggota role).
 * Sengaja TIDAK diberikan ke role admin: pemegangnya bisa memberi dirinya izin apa saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate(IzinAdmin::KelolaHakAkses->value, 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', IzinAdmin::KelolaHakAkses->value)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
