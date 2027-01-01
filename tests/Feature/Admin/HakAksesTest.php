<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Master\Models\Siswa;
use App\Modules\Sarpras\Enums\IzinSarpras;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HakAksesTest extends TestCase
{
    use RefreshDatabase;

    private const string KOMPONEN = 'admin::hak-akses';

    private function masukSebagaiSuperAdmin(): User
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Rahasia Super']);
        $this->actingAs($superAdmin);

        return $superAdmin;
    }

    public function test_hanya_super_admin_yang_bisa_membuka_hak_akses(): void
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);

        $this->assertFalse(Role::findByName(Peran::Admin->value, 'web')->hasPermissionTo(IzinAdmin::KelolaHakAkses->value));

        $this->actingAs($admin)->get(route('admin.hak-akses'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.beranda'))->assertDontSee(route('admin.hak-akses'), false);

        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin)->get(route('admin.hak-akses'))->assertOk()->assertSee('Admin');
        $this->actingAs($superAdmin)->get(route('admin.beranda'))->assertSee(route('admin.hak-akses'), false);
    }

    public function test_buat_ganti_nama_dan_hapus_role(): void
    {
        $this->masukSebagaiSuperAdmin();

        $komponen = Livewire::test(self::KOMPONEN)
            ->set('namaBaru', '  Tim   Adiwiyata ')
            ->call('buatRole')
            ->assertHasNoErrors()
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'Role Tim Adiwiyata dibuat'));

        $role = Role::findByName('Tim Adiwiyata', 'web');
        $komponen->assertSet('dipilih', $role->id)
            ->set('namaEdit', 'Tim Adiwiyata Sekolah')
            ->call('gantiNama')
            ->assertHasNoErrors();

        $this->assertSame('Tim Adiwiyata Sekolah', $role->refresh()->name);

        $komponen->call('hapusRole')->assertSet('dipilih', null);
        $this->assertNull(Role::query()->find($role->id));
    }

    public function test_nama_role_divalidasi_dan_tidak_boleh_kembar(): void
    {
        $this->masukSebagaiSuperAdmin();
        Role::findOrCreate('Operator Lab', 'web');
        $jumlahAwal = Role::query()->count();

        Livewire::test(self::KOMPONEN)
            ->set('namaBaru', 'operator lab')->call('buatRole')->assertHasErrors('namaBaru')
            ->set('namaBaru', 'ADMIN')->call('buatRole')->assertHasErrors('namaBaru')
            ->set('namaBaru', 'wali kelas')->call('buatRole')->assertHasErrors('namaBaru')
            ->set('namaBaru', 'Waka-Humas')->call('buatRole')->assertHasErrors('namaBaru')
            ->set('namaBaru', '<b>Guru</b>')->call('buatRole')->assertHasErrors(['namaBaru' => 'regex'])
            ->set('namaBaru', 'G')->call('buatRole')->assertHasErrors(['namaBaru' => 'min']);

        $this->assertSame($jumlahAwal, Role::query()->count());
    }

    public function test_role_default_tersedia_tanpa_izin_dan_terlindungi(): void
    {
        $this->masukSebagaiSuperAdmin();

        $izinInformasi = [IzinAdmin::AksesAdmin->value, IzinAdmin::KelolaBerita->value, IzinAdmin::KelolaPengumuman->value];

        foreach (Peran::cases() as $peran) {
            $role = Role::findByName($peran->value, 'web');

            if ($peran === Peran::TataUsaha) {
                $izinAdministrasi = array_map(fn (IzinAdministrasi $izin): string => $izin->value, IzinAdministrasi::cases());
                $this->assertEqualsCanonicalizing([...$izinInformasi, ...$izinAdministrasi], $role->permissions->pluck('name')->all(), 'Role tu hanya mendapat izin berita, pengumuman, dan Administrasi.');
            } elseif ($peran === Peran::WakaKurikulum) {
                $this->assertEqualsCanonicalizing([IzinAdministrasi::AksesAdministrasi->value, IzinAdministrasi::KelolaKalender->value], $role->permissions->pluck('name')->all(), 'Role waka-kurikulum hanya mendapat akses Administrasi dan kelola kalender.');
            } elseif ($peran === Peran::WakaSarpras) {
                $izinSarpras = array_map(fn (IzinSarpras $izin): string => $izin->value, IzinSarpras::cases());
                $this->assertEqualsCanonicalizing($izinSarpras, $role->permissions->pluck('name')->all(), 'Role waka-sarpras mendapat semua izin Sarpras.');
            } elseif ($peran === Peran::KepalaSekolah) {
                $this->assertEqualsCanonicalizing([IzinSarpras::AksesSarpras->value], $role->permissions->pluck('name')->all(), 'Role kepala-sekolah hanya mendapat akses lihat Sarpras.');
            } elseif ($peran === Peran::WakaHumas) {
                $this->assertEqualsCanonicalizing($izinInformasi, $role->permissions->pluck('name')->all(), 'Role waka-humas hanya mendapat izin berita dan pengumuman.');
            } elseif ($peran !== Peran::Admin) {
                $this->assertCount(0, $role->permissions, "Role {$peran->value} seharusnya belum punya izin.");
            }
        }

        $guru = Role::findByName(Peran::Guru->value, 'web');
        Livewire::test(self::KOMPONEN)
            ->assertSee('Kepala Sekolah')->assertSee('Waka Humas')->assertSee('Guru BK')->assertSee('Tata Usaha')
            ->call('buka', $guru->id)
            ->assertDontSee('Hapus role')
            ->call('hapusRole')
            ->assertHasErrors('namaEdit');

        $this->assertNotNull(Role::query()->find($guru->id));
    }

    public function test_role_sistem_tidak_bisa_diganti_nama_atau_dihapus(): void
    {
        $this->masukSebagaiSuperAdmin();
        $admin = Role::findByName(Peran::Admin->value, 'web');

        Livewire::test(self::KOMPONEN)
            ->call('buka', $admin->id)
            ->assertDontSee('Hapus role')
            ->set('namaEdit', 'Admin Baru')
            ->call('gantiNama')
            ->assertHasErrors('namaEdit')
            ->call('hapusRole')
            ->assertHasErrors('namaEdit');

        $this->assertSame(Peran::Admin->value, $admin->refresh()->name);
    }

    public function test_izin_role_disimpan_dan_langsung_berlaku_bagi_anggotanya(): void
    {
        $this->masukSebagaiSuperAdmin();
        $role = Role::findOrCreate('Operator', 'web');
        $operator = User::factory()->create()->assignRole($role);

        $this->assertFalse($operator->fresh()->can(IzinAdmin::LihatMaster->value));

        Livewire::test(self::KOMPONEN)
            ->call('buka', $role->id)
            ->assertSee('Lihat Data Master')
            ->assertSee('Sensitif')
            ->set('izinDipilih', [IzinAdmin::AksesAdmin->value, IzinAdmin::LihatMaster->value])
            ->call('simpanIzin')
            ->assertHasNoErrors()
            ->assertSee('2 izin');

        $this->actingAs($operator->fresh())->get(route('admin.master.siswa'))->assertOk();
        $this->actingAs($operator->fresh())->get(route('admin.pengguna'))->assertForbidden();
    }

    public function test_izin_yang_tidak_ada_ditolak(): void
    {
        $this->masukSebagaiSuperAdmin();
        $role = Role::findOrCreate('Operator', 'web');

        Livewire::test(self::KOMPONEN)
            ->call('buka', $role->id)
            ->set('izinDipilih', [IzinAdmin::AksesAdmin->value, 'izin.karangan'])
            ->call('simpanIzin')
            ->assertHasErrors('izinDipilih');

        $this->assertCount(0, $role->refresh()->permissions);
        $this->assertFalse(Permission::query()->where('name', 'izin.karangan')->exists());
    }

    public function test_tambah_dan_keluarkan_anggota_tanpa_pernah_menampilkan_super_admin(): void
    {
        $superAdmin = $this->masukSebagaiSuperAdmin();
        $role = Role::findOrCreate('Guru', 'web');
        $guru = User::factory()->create(['name' => 'Rina Guru']);

        $komponen = Livewire::test(self::KOMPONEN)
            ->call('buka', $role->id)
            ->set('cariAnggota', 'Rahasia')
            ->assertDontSee('Rahasia Super')
            ->set('cariAnggota', 'rina')
            ->assertSee('Rina Guru')
            ->call('tambahAnggota', $guru->id)
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'Rina Guru ditambahkan'));

        $this->assertTrue($guru->fresh()->hasRole('Guru'));

        $komponen->call('keluarkan', $guru->id)->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'dikeluarkan'));
        $this->assertFalse($guru->fresh()->hasRole('Guru'));

        Livewire::test(self::KOMPONEN)
            ->call('buka', $role->id)
            ->call('tambahAnggota', $superAdmin->id)
            ->assertNotFound();
        $this->assertFalse($superAdmin->fresh()->hasRole('Guru'));
    }

    public function test_satu_pengguna_bisa_punya_beberapa_role_dan_izinnya_digabung(): void
    {
        $this->masukSebagaiSuperAdmin();
        $guru = Role::findOrCreate('Guru', 'web');
        $operator = Role::findOrCreate('Operator', 'web');
        $guru->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $operator->givePermissionTo(IzinAdmin::SinkronDapodik->value);
        $user = User::factory()->create(['name' => 'Dua Peran']);

        Livewire::test(self::KOMPONEN)
            ->call('buka', $guru->id)->set('cariAnggota', 'Dua')->call('tambahAnggota', $user->id)
            ->call('buka', $operator->id)->set('cariAnggota', 'Dua')->call('tambahAnggota', $user->id);

        $this->actingAs($user->fresh())->get(route('admin.sinkron'))->assertOk();
    }

    public function test_izin_tak_dikenal_kode_tampil_di_kelompok_lainnya(): void
    {
        $this->masukSebagaiSuperAdmin();
        Permission::findOrCreate('lama.tidak.dipakai', 'web');
        $role = Role::findOrCreate('Operator', 'web');

        Livewire::test(self::KOMPONEN)
            ->call('buka', $role->id)
            ->assertSee('Lainnya')
            ->assertSee('lama.tidak.dipakai');
    }

    public function test_admin_tidak_bisa_memanggil_aksi_hak_akses_langsung(): void
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);
        $role = Role::findOrCreate('Guru', 'web');
        $this->actingAs($admin);

        Livewire::test(self::KOMPONEN)->assertForbidden();

        $this->assertFalse($admin->fresh()->can(IzinAdmin::KelolaHakAkses->value));
        $this->assertCount(0, $role->refresh()->permissions);
    }

    public function test_tombol_terapkan_role_otomatis_ke_akun_lama(): void
    {
        $this->masukSebagaiSuperAdmin();
        $akunSiswa = User::factory()->siswa(Siswa::factory()->create())->create();

        Livewire::test(self::KOMPONEN)
            ->assertSee('Terapkan ke 1 akun lama')
            ->call('terapkanPeranOtomatis')
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], '1 akun diperiksa, 1 akun mendapat role baru'));

        $this->assertTrue($akunSiswa->fresh()->hasRole(Peran::Siswa->value));
    }
}
