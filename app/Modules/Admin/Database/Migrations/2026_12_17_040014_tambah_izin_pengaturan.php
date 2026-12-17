<?php

use App\Modules\Admin\Enums\IzinAdmin;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin kelola Pengaturan. Sengaja belum diberikan ke role mana pun:
 * sementara hanya super-admin (lewat Gate::before).
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::findOrCreate(IzinAdmin::KelolaPengaturan->value, 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', IzinAdmin::KelolaPengaturan->value)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
