<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Models\Gtk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AkunGtkTest extends TestCase
{
    use RefreshDatabase;

    private const string KOMPONEN = 'admin::akun-gtk';

    private function masukSebagaiAdmin(): User
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_akses_halaman_dan_menu(): void
    {
        $this->actingAs(User::factory()->create())->get('http://admin.sisfo.test/akun-gtk')->assertForbidden();

        $this->masukSebagaiAdmin();
        $this->get('http://admin.sisfo.test/akun-gtk')->assertOk()->assertSee('Akun GTK');
        $this->get('http://admin.sisfo.test/')
            ->assertSee('href="'.route('admin.akun-gtk').'"', false)
            ->assertSee('href="'.route('admin.akun-siswa').'"', false);
    }

    public function test_daftar_menampilkan_pratinjau_username_dan_status_akun(): void
    {
        $this->masukSebagaiAdmin();
        Gtk::factory()->create(['nama' => 'Mutia Atmaja, S.Pd.', 'nip' => null]);
        Gtk::factory()->create(['nama' => 'Mutia Atmaja', 'nip' => null]);
        $sudah = Gtk::factory()->create(['nama' => 'Sudah Punya']);
        User::factory()->gtk($sudah)->create();
        Gtk::factory()->create(['nama' => 'Pensiun', 'aktif' => false]);

        Livewire::test(self::KOMPONEN)
            ->assertSee('mutiaatmaja')
            ->assertSee('mutiaatmaja2')
            ->assertSee('Sudah punya')
            ->assertDontSee('Pensiun')
            ->set('belumPunya', true)
            ->assertDontSee('Sudah Punya');
    }

    public function test_buat_akun_satu_gtk_dengan_email_pilihan(): void
    {
        $this->masukSebagaiAdmin();
        $gtk = Gtk::factory()->create(['nama' => 'Budi', 'email' => 'utama@contoh.test', 'email_alternatif' => 'kedua@contoh.test']);

        $komponen = Livewire::test(self::KOMPONEN)
            ->set("emailPilihan.{$gtk->ptk_id}", 'kedua@contoh.test')
            ->call('buatAkun', $gtk->ptk_id)
            ->assertSee('1 akun berhasil dibuat');

        $password = $komponen->get('hasil')[0]['password'];
        $komponen->assertSee($password);

        $this->assertSame('kedua@contoh.test', User::query()->where('ptk_id', $gtk->ptk_id)->value('email'));

        $komponen->call('tutupHasil')->assertDontSee($password)->assertSee('Sudah punya');
    }

    public function test_buat_akun_semua_hanya_untuk_yang_belum_punya(): void
    {
        $this->masukSebagaiAdmin();
        Gtk::factory()->count(3)->create();
        $sudah = Gtk::factory()->create();
        User::factory()->gtk($sudah)->create();
        Gtk::factory()->create(['aktif' => false]);

        Livewire::test(self::KOMPONEN)
            ->call('buatSemua')
            ->assertSet('hasil', fn (array $hasil): bool => count($hasil) === 3)
            ->assertSee('3 akun berhasil dibuat');

        $this->assertSame(4, User::query()->whereNotNull('ptk_id')->count());

        Livewire::test(self::KOMPONEN)
            ->call('buatSemua')
            ->assertSet('hasil', [])
            ->assertDispatched('toast', pesan: 'Semua GTK aktif sudah punya akun.', jenis: 'peringatan');
    }

    public function test_gtk_nonaktif_atau_id_diakali_ditolak(): void
    {
        $this->masukSebagaiAdmin();
        $nonaktif = Gtk::factory()->create(['aktif' => false]);

        Livewire::test(self::KOMPONEN)->call('buatAkun', $nonaktif->ptk_id)->assertNotFound();
        Livewire::test(self::KOMPONEN)->call('buatAkun', 'id-palsu')->assertNotFound();

        $this->assertSame(0, User::query()->whereNotNull('ptk_id')->count());
    }

    public function test_tanpa_izin_tidak_bisa_membuat_akun(): void
    {
        $this->actingAs(User::factory()->create());
        $gtk = Gtk::factory()->create();

        Livewire::test(self::KOMPONEN)->assertForbidden();

        $this->assertFalse(User::query()->where('ptk_id', $gtk->ptk_id)->exists());
    }
}
