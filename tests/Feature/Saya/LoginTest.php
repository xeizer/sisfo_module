<?php

namespace Tests\Feature\Saya;

use App\Models\User;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const string URL_SAYA = 'http://saya.sisfo.test';

    public function test_halaman_login_tampil_untuk_tamu(): void
    {
        $this->get(self::URL_SAYA.'/login')
            ->assertOk()
            ->assertSee('NISN / NIP / username / email')
            ->assertSee('Hubungi admin sekolah');
    }

    public function test_kerangka_halaman_memuat_favicon_ringan(): void
    {
        $this->get(self::URL_SAYA.'/login')
            ->assertOk()
            ->assertSee('rel="icon" href="'.asset('favicon.ico').'"', false)
            ->assertSee('href="'.asset('images/ikon-192.png').'"', false)
            ->assertSee('rel="apple-touch-icon" href="'.asset('apple-touch-icon.png').'"', false);

        foreach (['favicon.ico', 'images/ikon-192.png', 'apple-touch-icon.png'] as $berkas) {
            $this->assertFileExists(public_path($berkas));
            $this->assertGreaterThan(0, filesize(public_path($berkas)), $berkas.' kosong.');
        }
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get(self::URL_SAYA.'/')->assertRedirect(route('saya.login'));
        $this->get(self::URL_SAYA.'/ganti-password')->assertRedirect(route('saya.login'));
    }

    public function test_pengguna_yang_sudah_login_tidak_bisa_membuka_halaman_login(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(self::URL_SAYA.'/login')
            ->assertRedirect(route('saya.profil'));
    }

    public function test_login_dengan_nisn_nip_username_dan_email(): void
    {
        $siswa = User::factory()->siswa()->create(['password' => 'rahasia-siswa']);
        $guru = User::factory()->gtk()->create(['password' => 'rahasia-guru']);
        $guruTanpaNip = User::factory()->gtk(Gtk::factory()->create(['nip' => null]))
            ->create(['username' => 'mutiaatmaja', 'password' => 'rahasia-honorer']);

        $kasus = [
            [$siswa->username, 'rahasia-siswa', $siswa],
            [$guru->username, 'rahasia-guru', $guru],
            ['  MutiaAtmaja ', 'rahasia-honorer', $guruTanpaNip],
            [strtoupper($guru->email), 'rahasia-guru', $guru],
        ];

        foreach ($kasus as [$identitas, $password, $pemilik]) {
            Livewire::test('saya::login')
                ->set('identitas', $identitas)
                ->set('password', $password)
                ->call('masuk')
                ->assertHasNoErrors()
                ->assertRedirect(route('saya.profil'));

            $this->assertAuthenticatedAs($pemilik);
            $this->assertNotNull($pemilik->fresh()->terakhir_login_at);

            auth()->logout();
        }
    }

    public function test_password_salah_ditolak_dengan_pesan_indonesia(): void
    {
        $user = User::factory()->create();

        Livewire::test('saya::login')
            ->set('identitas', $user->username)
            ->set('password', 'salah')
            ->call('masuk')
            ->assertHasErrors('identitas')
            ->assertSee('Identitas atau password salah.')
            ->assertSet('password', '');

        $this->assertGuest();
    }

    public function test_isian_kosong_menampilkan_pesan_validasi_indonesia(): void
    {
        Livewire::test('saya::login')
            ->call('masuk')
            ->assertHasErrors(['identitas' => 'required', 'password' => 'required'])
            ->assertSee('NISN / NIP / username / email wajib diisi.');
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $user = User::factory()->create(['aktif' => false, 'password' => 'rahasia']);

        $this->assertLoginDitolak($user->username, 'rahasia');
    }

    public function test_akun_dengan_data_master_nonaktif_tidak_bisa_login(): void
    {
        $siswa = User::factory()->siswa(Siswa::factory()->create(['aktif' => false]))->create(['password' => 'rahasia']);
        $guru = User::factory()->gtk(Gtk::factory()->create(['aktif' => false]))->create(['password' => 'rahasia']);

        $this->assertLoginDitolak($siswa->username, 'rahasia');
        $this->assertLoginDitolak($guru->username, 'rahasia');
    }

    public function test_super_admin_tetap_bisa_login_walau_ditandai_nonaktif(): void
    {
        $user = User::factory()->superAdmin()->create(['aktif' => false, 'password' => 'rahasia']);

        Livewire::test('saya::login')
            ->set('identitas', $user->username)
            ->set('password', 'rahasia')
            ->call('masuk')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_percobaan_login_dibatasi_lima_kali_per_menit(): void
    {
        $user = User::factory()->create(['password' => 'rahasia']);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test('saya::login')
                ->set('identitas', $user->username)
                ->set('password', 'salah')
                ->call('masuk');
        }

        Livewire::test('saya::login')
            ->set('identitas', $user->username)
            ->set('password', 'rahasia')
            ->call('masuk')
            ->assertHasErrors('identitas')
            ->assertSee('Terlalu banyak percobaan masuk');

        $this->assertGuest();
    }

    public function test_akun_yang_dinonaktifkan_saat_login_langsung_dikeluarkan(): void
    {
        $siswa = Siswa::factory()->create();
        $user = User::factory()->siswa($siswa)->create();

        $this->actingAs($user)->get(self::URL_SAYA.'/')->assertOk();

        $siswa->update(['aktif' => false]);
        $user->refresh();

        $this->get(self::URL_SAYA.'/')
            ->assertRedirect(route('saya.login'))
            ->assertSessionHas('peringatan');

        $this->assertGuest();
    }

    public function test_keluar_harus_lewat_post(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(self::URL_SAYA.'/keluar')->assertMethodNotAllowed();
        $this->assertAuthenticatedAs($user);

        $this->post(self::URL_SAYA.'/keluar')->assertRedirect(route('saya.login'));
        $this->assertGuest();
    }

    public function test_akun_wajib_ganti_password_diarahkan_ke_halaman_ganti_password(): void
    {
        $user = User::factory()->wajibGantiPassword()->create();

        $this->actingAs($user)
            ->get(self::URL_SAYA.'/')
            ->assertRedirect(route('saya.ganti-password'));

        $this->get(self::URL_SAYA.'/ganti-password')
            ->assertOk()
            ->assertSee('Password Anda masih password awal dari admin.');
    }

    private function assertLoginDitolak(string $identitas, string $password): void
    {
        Livewire::test('saya::login')
            ->set('identitas', $identitas)
            ->set('password', $password)
            ->call('masuk')
            ->assertHasErrors('identitas')
            ->assertSee('Akun ini tidak aktif.');

        $this->assertGuest();
    }
}
