<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DataMasterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create()->assignRole(Peran::Admin->value);
    }

    /**
     * User yang boleh masuk Admin dan melihat Data Master, tapi tidak boleh mengubahnya.
     */
    private function pengamat(): User
    {
        Role::findOrCreate('pengamat', 'web')->givePermissionTo([IzinAdmin::AksesAdmin->value, IzinAdmin::LihatMaster->value]);

        return User::factory()->create()->assignRole('pengamat');
    }

    private function masukkanKeRombel(Siswa $siswa, Rombel $rombel): void
    {
        AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $siswa->peserta_didik_id,
        ]);
    }

    public function test_hak_akses_halaman_data_master(): void
    {
        $tanpaIzin = User::factory()->create();
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $hanyaAksesAdmin = User::factory()->create()->assignRole('hanya-admin');
        $admin = $this->admin();
        $superAdmin = User::factory()->superAdmin()->create();

        foreach (['siswa', 'gtk', 'rombel', 'jurusan'] as $halaman) {
            $url = route('admin.master.'.$halaman);

            $this->actingAs($tanpaIzin)->get($url)->assertForbidden();
            $this->actingAs($hanyaAksesAdmin)->get($url)->assertForbidden();
            $this->actingAs($admin)->get($url)->assertOk();
            $this->actingAs($superAdmin)->get($url)->assertOk();
        }

        $this->actingAs($hanyaAksesAdmin)->get(route('admin.beranda'))->assertDontSee('Data Master');
        $this->actingAs($admin)->get(route('admin.beranda'))
            ->assertSee('Data Master')
            ->assertSee(route('admin.master.jurusan'), false);
    }

    public function test_siswa_bisa_dicari_dan_difilter(): void
    {
        $this->actingAs($this->admin());
        $semester = Semester::factory()->aktif()->create();
        $kelasX = Rombel::factory()->create(['semester_id' => $semester->semester_id, 'nama' => 'X RPL 1', 'tingkat' => 10]);
        $kelasXI = Rombel::factory()->create(['semester_id' => $semester->semester_id, 'nama' => 'XI TKJ 1', 'tingkat' => 11]);

        $budi = Siswa::factory()->create(['nama' => 'Budi Santoso', 'nisn' => '0011223344']);
        $sari = Siswa::factory()->create(['nama' => 'Sari Lestari']);
        Siswa::factory()->create(['nama' => 'Alumni Lama', 'aktif' => false]);
        $this->masukkanKeRombel($budi, $kelasX);
        $this->masukkanKeRombel($sari, $kelasXI);

        Livewire::test('admin::master.siswa')
            ->assertSee('Budi Santoso')->assertSee('Sari Lestari')->assertDontSee('Alumni Lama')
            ->set('cari', 'budi')->assertSee('Budi Santoso')->assertDontSee('Sari Lestari')
            ->set('cari', '0011223344')->assertSee('Budi Santoso')->assertDontSee('Sari Lestari')
            ->set('cari', '')->set('tingkat', '11')->assertSee('Sari Lestari')->assertDontSee('Budi Santoso')
            ->set('tingkat', '')->set('rombel', $kelasX->rombongan_belajar_id)->assertSee('Budi Santoso')->assertDontSee('Sari Lestari')
            ->set('rombel', '')->set('status', 'nonaktif')->assertSee('Alumni Lama')->assertDontSee('Budi Santoso');
    }

    public function test_detail_siswa_menampilkan_data_pribadi_dan_status_akun(): void
    {
        $this->actingAs($this->pengamat());
        $siswa = Siswa::factory()->create(['nik' => '6171010101010001', 'nama_ibu' => 'Ibu Siti', 'alamat_jalan' => 'Jl. Merdeka 7']);
        User::factory()->siswa($siswa)->create(['username' => $siswa->nisn]);

        Livewire::test('admin::master.siswa')
            ->assertDontSee('6171010101010001')
            ->call('buka', $siswa->peserta_didik_id)
            ->assertSee('6171010101010001')
            ->assertSee('Ibu Siti')
            ->assertSee('Jl. Merdeka 7')
            ->assertSee($siswa->nisn)
            ->call('tutup')
            ->assertDontSee('6171010101010001');
    }

    public function test_detail_dengan_id_yang_tidak_ada_tidak_menampilkan_apa_pun(): void
    {
        $this->actingAs($this->admin());

        Livewire::test('admin::master.siswa')
            ->call('buka', 'id-palsu')
            ->assertDontSee('judul-detail', false);
    }

    public function test_admin_bisa_mengubah_gelar_gtk(): void
    {
        $this->actingAs($this->admin());
        $gtk = Gtk::factory()->create(['nama' => 'Ahmad Fauzi']);

        Livewire::test('admin::master.gtk')
            ->call('buka', $gtk->ptk_id)
            ->set('gelarDepan', 'Drs.')
            ->set('gelarBelakang', 'M.Pd.')
            ->assertSee('Drs. Ahmad Fauzi, M.Pd.')
            ->call('simpanGelar')
            ->assertHasNoErrors()
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'Gelar disimpan'));

        $gtk->refresh();
        $this->assertSame('Drs.', $gtk->gelar_depan);
        $this->assertSame('M.Pd.', $gtk->gelar_belakang);
        $this->assertSame('Drs. Ahmad Fauzi, M.Pd.', $gtk->nama_lengkap);
    }

    public function test_gelar_gtk_divalidasi_dan_bisa_dikosongkan(): void
    {
        $this->actingAs($this->admin());
        $gtk = Gtk::factory()->create(['gelar_depan' => 'Dr.', 'gelar_belakang' => 'S.Kom.']);

        Livewire::test('admin::master.gtk')
            ->call('buka', $gtk->ptk_id)
            ->assertSet('gelarDepan', 'Dr.')
            ->set('gelarDepan', '<script>')
            ->set('gelarBelakang', str_repeat('a', 51))
            ->call('simpanGelar')
            ->assertHasErrors(['gelarDepan' => 'regex', 'gelarBelakang' => 'max'])
            ->set('gelarDepan', '')
            ->set('gelarBelakang', '  ')
            ->call('simpanGelar')
            ->assertHasNoErrors();

        $gtk->refresh();
        $this->assertNull($gtk->gelar_depan);
        $this->assertNull($gtk->gelar_belakang);
    }

    public function test_tanpa_izin_kelola_tidak_bisa_mengubah_gelar_maupun_kelompok(): void
    {
        $this->actingAs($this->pengamat());
        $gtk = Gtk::factory()->create();
        $jurusan = Jurusan::factory()->create(['kelompok' => null]);

        Livewire::test('admin::master.gtk')
            ->call('buka', $gtk->ptk_id)
            ->assertDontSee('Simpan gelar')
            ->set('gelarDepan', 'Drs.')
            ->call('simpanGelar')
            ->assertForbidden();

        Livewire::test('admin::master.jurusan')
            ->assertDontSee('Ubah kelompok')
            ->call('edit', $jurusan->jurusan_id)
            ->assertForbidden();

        $this->assertNull($gtk->refresh()->gelar_depan);
        $this->assertNull($jurusan->refresh()->kelompok);
    }

    public function test_admin_bisa_mengisi_dan_mengosongkan_kelompok_jurusan(): void
    {
        $this->actingAs($this->admin());
        $lama = Jurusan::factory()->create(['nama' => 'Teknik Komputer dan Jaringan', 'kelompok' => null]);
        $baru = Jurusan::factory()->create(['nama' => 'Teknik Jaringan Komputer dan Telekomunikasi', 'kelompok' => 'TKJ']);

        Livewire::test('admin::master.jurusan')
            ->assertSee('Belum diisi')
            ->call('edit', $lama->jurusan_id)
            ->assertSet('kelompok', '')
            ->set('kelompok', '  TKJ ')
            ->call('simpan')
            ->assertHasNoErrors()
            ->assertSet('diedit', null)
            ->assertDispatched('toast', pesan: 'Kelompok Teknik Komputer dan Jaringan disimpan: TKJ.');

        $this->assertSame('TKJ', $lama->refresh()->kelompok);

        Livewire::test('admin::master.jurusan')
            ->call('edit', $baru->jurusan_id)
            ->set('kelompok', '')
            ->call('simpan')
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'dikosongkan'));

        $this->assertNull($baru->refresh()->kelompok);
    }

    public function test_rombel_difilter_per_semester_dan_jenis_beserta_anggotanya(): void
    {
        $this->actingAs($this->admin());
        $aktif = Semester::factory()->aktif()->create(['semester_id' => '20261']);
        $lalu = Semester::factory()->create(['semester_id' => '20252', 'aktif' => false]);

        $kelas = Rombel::factory()->create(['semester_id' => $aktif->semester_id, 'nama' => 'X RPL 1']);
        Rombel::factory()->ekskul()->create(['semester_id' => $aktif->semester_id, 'nama' => 'Ekskul Pramuka']);
        Rombel::factory()->create(['semester_id' => $lalu->semester_id, 'nama' => 'XII Semester Lalu']);

        $anggota = Siswa::factory()->create(['nama' => 'Anggota Kelas']);
        $this->masukkanKeRombel($anggota, $kelas);

        Livewire::test('admin::master.rombel')
            ->assertSet('semester', '20261')
            ->assertSee('X RPL 1')->assertDontSee('Ekskul Pramuka')->assertDontSee('XII Semester Lalu')
            ->call('buka', $kelas->rombongan_belajar_id)
            ->assertSee('Anggota Kelas')
            ->call('tutup')
            ->set('jenis', 'ekskul')->assertSee('Ekskul Pramuka')->assertDontSee('X RPL 1')
            ->set('jenis', 'kelas')->set('semester', '20252')->assertSee('XII Semester Lalu')->assertDontSee('X RPL 1');
    }

    public function test_nik_tidak_ikut_keluar_saat_model_diubah_ke_array(): void
    {
        $siswa = Siswa::factory()->create();
        $gtk = Gtk::factory()->create(['nik' => '6171020202020002']);

        $this->assertArrayNotHasKey('nik', $siswa->toArray());
        $this->assertArrayNotHasKey('nik', $gtk->toArray());
        $this->assertSame('6171020202020002', $gtk->nik);
    }
}
