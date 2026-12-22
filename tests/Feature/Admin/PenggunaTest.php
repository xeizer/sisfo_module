<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PenggunaTest extends TestCase
{
    use RefreshDatabase;

    private const string KOMPONEN = 'admin::pengguna';

    private function admin(): User
    {
        return User::factory()->create(['name' => 'Admin Sekolah'])->assignRole(Peran::Admin->value);
    }

    public function test_daftar_menampilkan_pengguna_tanpa_super_admin(): void
    {
        User::factory()->superAdmin()->create(['name' => 'Penguasa Tersembunyi', 'username' => 'rahasia']);
        User::factory()->create(['name' => 'Budi Santoso']);

        $this->actingAs($this->admin())
            ->get('http://admin.sisfo.test/pengguna')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Penguasa Tersembunyi');

        Livewire::test(self::KOMPONEN)
            ->set('cari', 'rahasia')
            ->assertDontSee('Penguasa Tersembunyi')
            ->assertSee('Tidak ada pengguna yang cocok');
    }

    public function test_pencarian_tanpa_beda_huruf_besar_kecil(): void
    {
        $this->actingAs($this->admin());
        User::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi']);
        User::factory()->create(['name' => 'Ani Lestari', 'username' => 'ani', 'email' => 'ani@contoh.test']);

        Livewire::test(self::KOMPONEN)
            ->set('cari', 'BUDI')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Ani Lestari')
            ->set('cari', 'ani@contoh')
            ->assertSee('Ani Lestari')
            ->assertDontSee('Budi Santoso');
    }

    public function test_filter_jenis_status_dan_role(): void
    {
        $this->actingAs($this->admin());
        User::factory()->gtk(Gtk::factory()->create(['nama' => 'Guru Matematika']))->create();
        User::factory()->siswa(Siswa::factory()->create(['nama' => 'Siswa Teladan']))->create();
        User::factory()->create(['name' => 'Akun Nonaktif', 'aktif' => false]);

        Livewire::test(self::KOMPONEN)
            ->set('jenis', 'gtk')->assertSee('Guru Matematika')->assertDontSee('Siswa Teladan')
            ->set('jenis', 'siswa')->assertSee('Siswa Teladan')->assertDontSee('Guru Matematika')
            ->set('jenis', '')->set('status', 'nonaktif')->assertSee('Akun Nonaktif')->assertDontSee('Siswa Teladan')
            ->set('status', '')->set('role', 'admin')->assertSee('Admin Sekolah')->assertDontSee('Siswa Teladan')
            ->set('role', 'tanpa')->assertSee('Siswa Teladan')->assertDontSee('Admin Sekolah');
    }

    public function test_status_data_master_nonaktif_ditandai(): void
    {
        $this->actingAs($this->admin());
        User::factory()->siswa(Siswa::factory()->create(['nama' => 'Alumni 2025', 'aktif' => false]))->create();

        Livewire::test(self::KOMPONEN)->assertSee('Alumni 2025')->assertSee('Data Master nonaktif');
    }

    public function test_admin_bisa_menonaktifkan_dan_mengaktifkan_pengguna(): void
    {
        $this->actingAs($this->admin());
        $target = User::factory()->create(['name' => 'Budi']);

        Livewire::test(self::KOMPONEN)
            ->call('ubahStatus', $target->id)
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'Akun Budi dinonaktifkan'));

        $this->assertFalse($target->fresh()->aktif);
        $this->assertFalse($target->fresh()->bolehLogin());

        Livewire::test(self::KOMPONEN)->call('ubahStatus', $target->id);
        $this->assertTrue($target->fresh()->aktif);
    }

    public function test_reset_password_ditampilkan_sekali_dan_wajib_diganti(): void
    {
        $this->actingAs($this->admin());
        $target = User::factory()->create(['name' => 'Budi']);
        $hashLama = $target->password;

        $komponen = Livewire::test(self::KOMPONEN)->call('resetPassword', $target->id);

        $password = $komponen->get('passwordBaru');
        $this->assertMatchesRegularExpression('/^[a-km-np-zA-HJ-NP-Z2-9]{10}$/', $password, 'Password harus 10 karakter tanpa huruf/angka yang mirip.');
        $komponen->assertSee($password)->assertSee('Password baru untuk Budi');

        $target->refresh();
        $this->assertNotSame($hashLama, $target->password);
        $this->assertTrue(Hash::check($password, $target->password));
        $this->assertTrue($target->wajib_ganti_password);

        $komponen->call('tutupPassword')->assertSet('passwordBaru', null)->assertDontSee($password);
    }

    public function test_admin_tidak_bisa_mengubah_sesama_admin(): void
    {
        $this->actingAs($this->admin());
        $adminLain = User::factory()->create(['name' => 'Admin Lain'])->assignRole(Peran::Admin->value);

        Livewire::test(self::KOMPONEN)
            ->assertSee('Admin Lain')
            ->assertSee('Dikelola super-admin')
            ->assertDontSeeHtml('wire:click="ubahStatus('.$adminLain->id.')"');

        Livewire::test(self::KOMPONEN)->call('ubahStatus', $adminLain->id)->assertForbidden();
        Livewire::test(self::KOMPONEN)->call('resetPassword', $adminLain->id)->assertForbidden();

        $this->assertTrue($adminLain->fresh()->aktif);
    }

    public function test_tidak_bisa_mengubah_akun_sendiri(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(self::KOMPONEN)->assertSee('Akun Anda');
        Livewire::test(self::KOMPONEN)->call('ubahStatus', $admin->id)->assertForbidden();

        $this->assertTrue($admin->fresh()->aktif);
    }

    public function test_super_admin_tidak_bisa_dimuat_lewat_id_yang_diakali(): void
    {
        $this->actingAs($this->admin());
        $superAdmin = User::factory()->superAdmin()->create();

        Livewire::test(self::KOMPONEN)->call('ubahStatus', $superAdmin->id)->assertNotFound();
        Livewire::test(self::KOMPONEN)->call('resetPassword', $superAdmin->id)->assertNotFound();

        $this->assertTrue($superAdmin->fresh()->aktif);
    }

    public function test_hanya_super_admin_yang_bisa_mengatur_admin(): void
    {
        $target = User::factory()->create(['name' => 'Calon Admin']);

        $this->actingAs($this->admin());
        Livewire::test(self::KOMPONEN)
            ->assertDontSee('Jadikan admin')
            ->call('aturAdmin', $target->id)
            ->assertForbidden();
        $this->assertFalse($target->fresh()->hasRole(Peran::Admin->value));

        $this->actingAs(User::factory()->superAdmin()->create());
        Livewire::test(self::KOMPONEN)
            ->assertSee('Jadikan admin')
            ->call('aturAdmin', $target->id)
            ->assertDispatched('toast', pesan: 'Calon Admin sekarang menjadi admin.');
        $this->assertTrue($target->fresh()->hasRole(Peran::Admin->value));

        Livewire::test(self::KOMPONEN)->call('aturAdmin', $target->id);
        $this->assertFalse($target->fresh()->hasRole(Peran::Admin->value));
    }

    public function test_daftar_kosong_menampilkan_keterangan(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(self::KOMPONEN)->assertSee('Belum ada pengguna');
    }
}
