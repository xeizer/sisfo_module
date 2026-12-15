<?php

namespace Tests\Feature\Saya;

use App\Models\User;
use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilTest extends TestCase
{
    use RefreshDatabase;

    private const string URL_PROFIL = 'http://saya.sisfo.test/';

    public function test_siswa_melihat_data_dan_kelasnya_sendiri_tanpa_nik(): void
    {
        $semester = Semester::factory()->aktif()->create();
        $wali = Gtk::factory()->create(['nama' => 'Budi Santoso', 'gelar_belakang' => 'S.Pd']);
        $kelas = Rombel::factory()->create(['semester_id' => $semester->semester_id, 'nama' => 'X AKL 1', 'ptk_id' => $wali->ptk_id]);
        $siswa = Siswa::factory()->create(['nama' => 'Ani Lestari', 'nik' => '6171999999999999']);
        AnggotaRombel::create(['anggota_rombel_id' => fake()->uuid(), 'rombongan_belajar_id' => $kelas->rombongan_belajar_id, 'peserta_didik_id' => $siswa->peserta_didik_id]);

        $siswaLain = Siswa::factory()->create(['nama' => 'Siswa Lain']);

        $this->actingAs(User::factory()->siswa($siswa)->create())
            ->get(self::URL_PROFIL)
            ->assertOk()
            ->assertSee('Ani Lestari')
            ->assertSee($siswa->nisn)
            ->assertSee('X AKL 1')
            ->assertSee('Budi Santoso, S.Pd')
            ->assertDontSee('6171999999999999')
            ->assertDontSee($siswaLain->nama);
    }

    public function test_gtk_melihat_nama_bergelar_dan_rombel_yang_diwalikan(): void
    {
        $semester = Semester::factory()->aktif()->create();
        $gtk = Gtk::factory()->create(['nama' => 'Siti Aminah', 'gelar_depan' => 'Dra.']);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'nama' => 'XI RPL 2', 'ptk_id' => $gtk->ptk_id]);
        Rombel::factory()->create(['nama' => 'Kelas Semester Lain', 'ptk_id' => $gtk->ptk_id]);

        $this->actingAs(User::factory()->gtk($gtk)->create())
            ->get(self::URL_PROFIL)
            ->assertOk()
            ->assertSee('Dra. Siti Aminah')
            ->assertSee($gtk->nip)
            ->assertSee('XI RPL 2')
            ->assertDontSee('Kelas Semester Lain')
            ->assertDontSee($gtk->nik);
    }

    public function test_akun_tanpa_data_master_menampilkan_keterangan(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(self::URL_PROFIL)
            ->assertOk()
            ->assertSee('Super-admin')
            ->assertSee('tidak terhubung ke data GTK maupun siswa');
    }
}
