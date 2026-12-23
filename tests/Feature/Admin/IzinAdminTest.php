<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IzinAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_membuat_izin_dan_role_admin(): void
    {
        foreach (IzinAdmin::cases() as $izin) {
            $this->assertTrue(Permission::query()->where('name', $izin->value)->where('guard_name', 'web')->exists(), "Izin {$izin->value} belum ada.");
        }

        $this->assertEqualsCanonicalizing(
            [IzinAdmin::AksesAdmin->value, IzinAdmin::LihatPengguna->value, IzinAdmin::KelolaPengguna->value, IzinAdmin::BuatAkun->value, IzinAdmin::SinkronDapodik->value, IzinAdmin::LihatMaster->value, IzinAdmin::KelolaMaster->value, IzinAdmin::KelolaProfil->value, IzinAdmin::KelolaBerita->value, IzinAdmin::KelolaPengumuman->value],
            Role::findByName(Peran::Admin->value, 'web')->permissions->pluck('name')->filter(fn (string $nama): bool => str_starts_with($nama, 'admin.'))->values()->all(),
            'Role admin sengaja tidak mendapat izin kelola pengaturan (sementara hanya super-admin).',
        );
    }

    public function test_role_admin_bisa_masuk_admin_dan_melihat_menu_pengguna(): void
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);

        $this->actingAs($admin)
            ->get('http://admin.sisfo.test/')
            ->assertOk()
            ->assertSee('href="'.route('admin.pengguna').'"', false);

        $this->actingAs($admin)->get('http://admin.sisfo.test/pengguna')->assertOk();
    }

    public function test_pengguna_tanpa_izin_ditolak_dari_semua_halaman_admin(): void
    {
        $pengguna = User::factory()->create();

        $this->actingAs($pengguna)->get('http://admin.sisfo.test/')->assertForbidden();
        $this->actingAs($pengguna)->get('http://admin.sisfo.test/pengguna')->assertForbidden();
    }

    public function test_menu_pengguna_disembunyikan_bila_tidak_punya_izin_melihat(): void
    {
        Role::findOrCreate('uji-akses-saja', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $pengguna = User::factory()->create()->assignRole('uji-akses-saja');

        $this->actingAs($pengguna)
            ->get('http://admin.sisfo.test/')
            ->assertOk()
            ->assertDontSee('href="'.route('admin.pengguna').'"', false);

        $this->actingAs($pengguna)->get('http://admin.sisfo.test/pengguna')->assertForbidden();
    }
}
