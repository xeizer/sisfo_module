<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Isi izin modul Admin dan role "admin". Aman dijalankan berulang (findOrCreate),
 * sehingga saat deploy cukup `php artisan migrate --force` tanpa seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Daftar eksplisit: izin yang ditambahkan belakangan punya migration sendiri.
        $izin = collect([IzinAdmin::AksesAdmin, IzinAdmin::LihatPengguna, IzinAdmin::KelolaPengguna])
            ->map(fn (IzinAdmin $izin): Permission => Permission::findOrCreate($izin->value, 'web'));

        Role::findOrCreate(Peran::Admin->value, 'web')->givePermissionTo($izin);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()->where('name', Peran::Admin->value)->where('guard_name', 'web')->delete();
        Permission::query()
            ->whereIn('name', [IzinAdmin::AksesAdmin->value, IzinAdmin::LihatPengguna->value, IzinAdmin::KelolaPengguna->value])
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
