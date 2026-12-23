<?php

namespace Tests\Feature\Administrasi;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AksesAdministrasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_memberi_izin_administrasi_ke_admin_dan_tu(): void
    {
        $semuaIzin = array_map(fn (IzinAdministrasi $izin): string => $izin->value, IzinAdministrasi::cases());

        foreach ([Peran::Admin, Peran::TataUsaha] as $peran) {
            $milikRole = Role::findByName($peran->value, 'web')->permissions->pluck('name')->all();
            $this->assertEmpty(array_diff($semuaIzin, $milikRole), "Role {$peran->value} belum mendapat semua izin Administrasi.");
        }

        $this->assertSame(IzinAdministrasi::class, config('sisfo.izin.Administrasi'), 'Izin Administrasi harus tampil di halaman Hak Akses.');
        $this->assertArrayNotHasKey('administrasi', config('sisfo.modul_segera'));
    }

    public function test_tamu_diarahkan_ke_login_dan_pengguna_tanpa_izin_ditolak(): void
    {
        $this->get(route('administrasi.beranda'))->assertRedirect();

        $biasa = User::factory()->create()->assignRole(Peran::Guru->value);
        foreach (['administrasi.beranda', 'administrasi.kop-surat', 'administrasi.penanda-tangan'] as $rute) {
            $this->actingAs($biasa)->get(route($rute))->assertForbidden();
        }
    }

    public function test_tu_bisa_membuka_semua_halaman_dengan_label_administrasi(): void
    {
        $tu = User::factory()->create()->assignRole(Peran::TataUsaha->value);

        $this->actingAs($tu)->get(route('administrasi.beranda'))
            ->assertOk()
            ->assertSee('Administrasi')
            ->assertSee('Absensi Guru Mengajar')
            ->assertSee('Buku Piket Sekolah')
            ->assertSee(route('administrasi.kop-surat'), false);

        $this->actingAs($tu)->get(route('administrasi.kop-surat'))->assertOk()->assertSee('Kop Surat');
        $this->actingAs($tu)->get(route('administrasi.penanda-tangan'))->assertOk()->assertSee('Waka Kurikulum');
    }

    public function test_izin_akses_saja_tidak_bisa_mengatur_kop_dan_menu_pengaturan_disembunyikan(): void
    {
        Role::findOrCreate('hanya-akses', 'web')->givePermissionTo(IzinAdministrasi::AksesAdministrasi->value);
        $pengguna = User::factory()->create()->assignRole('hanya-akses');

        $this->actingAs($pengguna)->get(route('administrasi.beranda'))
            ->assertOk()
            ->assertDontSee(route('administrasi.kop-surat'), false)
            ->assertDontSee('Cetak PDF')
            ->assertSee('belum punya izin mencetak');

        $this->actingAs($pengguna)->get(route('administrasi.kop-surat'))->assertForbidden();
        $this->actingAs($pengguna)->get(route('administrasi.penanda-tangan'))->assertForbidden();
    }

    public function test_tautan_administrasi_di_admin_hanya_untuk_pemilik_izin(): void
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);
        $this->actingAs($admin)->get(route('admin.beranda'))->assertSee(route('administrasi.beranda'), false);

        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo('admin.akses');
        $tanpaAdministrasi = User::factory()->create()->assignRole('hanya-admin');
        $this->actingAs($tanpaAdministrasi)->get(route('admin.beranda'))->assertDontSee(route('administrasi.beranda'), false);
    }
}
