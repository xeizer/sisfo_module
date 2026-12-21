<?php

namespace Tests\Feature\Home;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BerandaTest extends TestCase
{
    use RefreshDatabase;

    private function urlBeranda(): string
    {
        return 'http://'.config('sisfo.domain').'/';
    }

    private function buatSekolah(): Sekolah
    {
        return Sekolah::create([
            'sekolah_id' => 'a1b2c3',
            'npsn' => '30107398',
            'nama' => 'SMKN 7 PONTIANAK',
            'status_sekolah' => 'Negeri',
            'alamat_jalan' => 'JL. TANJUNG RAYA 2',
            'desa_kelurahan' => 'Saigon',
            'kecamatan' => 'Kec. Pontianak Timur',
            'kabupaten_kota' => 'Kota Pontianak',
            'provinsi' => 'Prov. Kalimantan Barat',
            'kode_pos' => '78232',
            'nomor_telepon' => '(0561) 123456',
            'email' => 'sekolah@contoh.sch.id',
            'lintang' => '-0.0263',
            'bujur' => '109.3425',
        ]);
    }

    public function test_tamu_melihat_identitas_angka_dan_kepala_sekolah(): void
    {
        $this->buatSekolah();
        $semester = Semester::factory()->aktif()->create();
        Rombel::factory()->count(2)->create(['semester_id' => $semester->semester_id]);
        Rombel::factory()->ekskul()->create(['semester_id' => $semester->semester_id]);
        Siswa::factory()->count(3)->create();
        Siswa::factory()->create(['aktif' => false]);
        $kepsek = Gtk::factory()->create(['nama' => 'Budi Santoso', 'gelar_depan' => 'Drs.', 'gelar_belakang' => 'M.Pd.', 'jenis_ptk' => 'Kepala Sekolah']);
        Pengaturan::simpan([Pengaturan::SAMBUTAN => 'Selamat datang di sekolah kami.']);

        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('NPSN 30107398')
            ->assertSee('Sekolah Negeri')
            ->assertSeeInOrder(['3', 'Siswa aktif'])
            ->assertSeeInOrder(['2', 'Rombongan belajar'])
            ->assertSee('Drs. Budi Santoso, M.Pd.')
            ->assertSee('Selamat datang di sekolah kami.')
            ->assertSee('Jl. Tanjung Raya 2, Saigon, Kec. Pontianak Timur, Kota Pontianak, Kalimantan Barat 78232')
            ->assertSee('tel:0561123456', false)
            ->assertSee('https://www.google.com/maps', false)
            ->assertDontSee($kepsek->nik)
            ->assertDontSee($kepsek->nip);
    }

    public function test_bagian_kosong_tidak_ditampilkan(): void
    {
        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertDontSee('id="profil"', false)
            ->assertDontSee('id="visi"', false)
            ->assertDontSee('id="jurusan"', false)
            ->assertDontSee('id="kontak"', false)
            ->assertDontSee('href="#jurusan"', false)
            ->assertSee('id="layanan"', false);
    }

    public function test_isi_profil_tampil_dan_teks_di_escape(): void
    {
        Pengaturan::simpan([
            Pengaturan::TAGLINE => 'Unggul <script>alert(1)</script>',
            Pengaturan::VISI => 'Menjadi sekolah unggulan.',
            Pengaturan::MISI => "Misi pertama\n\nMisi kedua",
            Pengaturan::TUJUAN => 'Lulusan siap kerja.',
            'profil.instagram' => 'https://instagram.com/smkn7',
        ]);

        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('Unggul &lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Menjadi sekolah unggulan.')
            ->assertSeeInOrder(['Misi pertama', 'Misi kedua'])
            ->assertSee('Lulusan siap kerja.')
            ->assertSee('href="#visi"', false)
            ->assertSee('https://instagram.com/smkn7', false);
    }

    public function test_program_keahlian_digabung_per_kelompok_dan_bisa_diganti_namanya(): void
    {
        $semester = Semester::factory()->aktif()->create();
        $lama = Jurusan::factory()->create(['nama' => 'Teknik Komputer dan Jaringan', 'kelompok' => 'TJKT']);
        $baru = Jurusan::factory()->create(['nama' => 'Teknik Jaringan Komputer dan Telekomunikasi', 'kelompok' => 'TJKT']);
        $tanpaKelompok = Jurusan::factory()->create(['nama' => 'Teknik Otomotif', 'kelompok' => null]);
        $tidakAktif = Jurusan::factory()->create(['nama' => 'Jurusan Tanpa Rombel']);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $lama->jurusan_id]);
        Rombel::factory()->count(2)->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $baru->jurusan_id]);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $tanpaKelompok->jurusan_id]);
        Rombel::factory()->create(['jurusan_id' => $tidakAktif->jurusan_id]);

        Pengaturan::simpan([Pengaturan::PROGRAM_KEAHLIAN => json_encode([
            'jurusan:'.$tanpaKelompok->jurusan_id => ['nama' => 'Teknik Kendaraan Ringan', 'deskripsi' => 'Servis mobil.', 'foto' => null],
        ])]);

        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('TJKT')
            ->assertSee('Teknik Jaringan Komputer dan Telekomunikasi')
            ->assertDontSee('Teknik Komputer dan Jaringan')
            ->assertSee('3 rombel aktif')
            ->assertSee('Teknik Kendaraan Ringan')
            ->assertSee('Servis mobil.')
            ->assertDontSee('Teknik Otomotif')
            ->assertDontSee('Jurusan Tanpa Rombel');
    }

    public function test_tombol_masuk_untuk_tamu_dan_nama_untuk_pengguna_login(): void
    {
        $this->get($this->urlBeranda())->assertSee(route('saya.login'), false);

        $this->actingAs(User::factory()->create(['name' => 'Operator Sekolah']))
            ->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('Operator Sekolah')
            ->assertSee(route('saya.profil'), false);
    }
}
