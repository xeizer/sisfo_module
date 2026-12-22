<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin mengelola berita dan pengumuman, diberikan ke role admin, TU, dan Waka Humas.
 * TU dan Waka Humas sekaligus diberi izin masuk Admin agar bisa membuka halamannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $izinInformasi = [
            Permission::findOrCreate(IzinAdmin::KelolaBerita->value, 'web'),
            Permission::findOrCreate(IzinAdmin::KelolaPengumuman->value, 'web'),
        ];
        $aksesAdmin = Permission::findOrCreate(IzinAdmin::AksesAdmin->value, 'web');

        Role::findOrCreate(Peran::Admin->value, 'web')->givePermissionTo($izinInformasi);

        foreach ([Peran::TataUsaha, Peran::WakaHumas] as $peran) {
            Role::findOrCreate($peran->value, 'web')->givePermissionTo([$aksesAdmin, ...$izinInformasi]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()
            ->whereIn('name', [IzinAdmin::KelolaBerita->value, IzinAdmin::KelolaPengumuman->value])
            ->where('guard_name', 'web')
            ->delete();

        foreach ([Peran::TataUsaha, Peran::WakaHumas] as $peran) {
            Role::query()->where('name', $peran->value)->where('guard_name', 'web')->first()?->revokePermissionTo(IzinAdmin::AksesAdmin->value);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
