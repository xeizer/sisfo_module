<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin melihat Data Master dan mengelola kolom lokalnya (gelar GTK, kelompok jurusan).
 * Keduanya diberikan ke role admin.
 */
return new class extends Migration
{
    /**
     * @var list<IzinAdmin>
     */
    private array $izin = [IzinAdmin::LihatMaster, IzinAdmin::KelolaMaster];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::findOrCreate(Peran::Admin->value, 'web');

        foreach ($this->izin as $izin) {
            $admin->givePermissionTo(Permission::findOrCreate($izin->value, 'web'));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()
            ->whereIn('name', array_map(fn (IzinAdmin $izin): string => $izin->value, $this->izin))
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
