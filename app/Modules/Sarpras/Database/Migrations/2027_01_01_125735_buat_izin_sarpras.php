<?php

use App\Modules\Admin\Enums\Peran;
use App\Modules\Sarpras\Enums\IzinSarpras;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin modul Sarpras: semua untuk role admin dan waka-sarpras, akses (melihat) untuk kepala-sekolah.
 * Aman dijalankan berulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $izin = collect(IzinSarpras::cases())
            ->map(fn (IzinSarpras $izin): Permission => Permission::findOrCreate($izin->value, 'web'));

        foreach ([Peran::Admin, Peran::WakaSarpras] as $peran) {
            Role::findOrCreate($peran->value, 'web')->givePermissionTo($izin);
        }
        Role::findOrCreate(Peran::KepalaSekolah->value, 'web')->givePermissionTo(IzinSarpras::AksesSarpras->value);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()
            ->whereIn('name', array_map(fn (IzinSarpras $izin): string => $izin->value, IzinSarpras::cases()))
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
