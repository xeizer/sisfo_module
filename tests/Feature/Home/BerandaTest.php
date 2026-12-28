<?php

namespace Tests\Feature\Home;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Home\Services\DataBeranda;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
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
            ->assertSee('id="layanan"', false)
            ->assertDontSee('data-toast', false);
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

    public function test_beranda_memakai_favicon_bersama_bukan_logo_ukuran_penuh(): void
    {
        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('rel="icon" href="'.asset('favicon.ico').'"', false)
            ->assertDontSee('rel="icon" href="'.Pengaturan::urlLogo().'"', false);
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

    /**
     * @param  list<string|null>  $keterangan
     */
    private function isiGaleri(array $keterangan): void
    {
        Pengaturan::simpan([Pengaturan::GALERI => json_encode(array_map(
            fn (?string $teks, int $nomor): array => ['foto' => 'profil/galeri-'.$nomor.'.jpg', 'keterangan' => $teks],
            $keterangan,
            array_keys($keterangan),
        ))]);
    }

    public function test_kolase_hero_memakai_tiga_foto_galeri_pertama(): void
    {
        $this->isiGaleri(['Gerbang <b>depan</b>', 'Lapangan', 'Upacara', 'Kantin']);
        Pengaturan::simpan([Pengaturan::FOTO_HERO => 'profil/hero.jpg', Pengaturan::SAMBUTAN => 'Halo.']);

        $respons = $this->get($this->urlBeranda())->assertOk();
        $html = $respons->getContent();
        $awalIsi = strpos($html, '<main');
        $hero = substr($html, $awalIsi, strpos($html, 'aria-label="Sekolah dalam angka"') - $awalIsi);

        foreach ([0, 1, 2] as $nomor) {
            $this->assertStringContainsString('storage/profil/galeri-'.$nomor.'.jpg', $hero);
        }
        $this->assertStringNotContainsString('galeri-3.jpg', $hero);
        $this->assertStringNotContainsString('storage/profil/hero.jpg', $hero);

        $respons->assertSee('id="galeri"', false)
            ->assertSee('href="#galeri"', false)
            ->assertSee('storage/profil/galeri-3.jpg', false)
            ->assertSee('Gerbang &lt;b&gt;depan&lt;/b&gt;', false)
            ->assertDontSee('Gerbang <b>depan</b>', false)
            ->assertSee('property="og:image" content="'.asset('storage/profil/hero.jpg').'"', false);

        // Latar sambutan memakai foto galeri ke-2.
        $sambutan = substr($html, strpos($html, 'id="profil"'), 600);
        $this->assertStringContainsString('storage/profil/galeri-1.jpg', $sambutan);
    }

    public function test_tanpa_galeri_foto_hero_jadi_cadangan_dan_galeri_disembunyikan(): void
    {
        Pengaturan::simpan([Pengaturan::FOTO_HERO => 'profil/hero.jpg']);

        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('storage/profil/hero.jpg', false)
            ->assertDontSee('id="galeri"', false)
            ->assertDontSee('href="#galeri"', false)
            ->assertDontSee('pratinjau-galeri', false);
    }

    public function test_og_image_memakai_foto_galeri_bila_foto_hero_kosong(): void
    {
        $this->isiGaleri([null]);

        $this->get($this->urlBeranda())
            ->assertSee('property="og:image" content="'.asset('storage/profil/galeri-0.jpg').'"', false)
            ->assertSee('alt="Foto galeri 1"', false);
    }

    public function test_logo_program_tampil_di_pita_dan_kartu(): void
    {
        $semester = Semester::factory()->aktif()->create();
        $dkv = Jurusan::factory()->create(['nama' => 'Desain Komunikasi Visual', 'kelompok' => 'DKV']);
        $to = Jurusan::factory()->create(['nama' => 'Teknik Sepeda Motor', 'kelompok' => 'TO']);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $dkv->jurusan_id]);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $to->jurusan_id]);

        $this->get($this->urlBeranda())->assertDontSee('alt="Logo DKV"', false);

        Pengaturan::simpan([Pengaturan::PROGRAM_KEAHLIAN => json_encode(['DKV' => ['logo' => 'profil/logo-dkv.png']])]);

        $html = $this->get($this->urlBeranda())->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'storage/profil/logo-dkv.png'));
        $this->assertStringContainsString('alt="Logo DKV"', $html);
        $this->assertStringNotContainsString('alt="Logo TO"', $html);
    }

    public function test_jumlah_program_keahlian_dihitung_per_kelompok_saja(): void
    {
        $semester = Semester::factory()->aktif()->create();
        $tanpaKelompok = Jurusan::factory()->create(['nama' => 'Teknik Otomotif', 'kelompok' => null]);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $tanpaKelompok->jurusan_id]);

        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('Teknik Otomotif')
            ->assertDontSee('Program keahlian</dt>', false)
            ->assertSee('sm:grid-cols-3', false);

        Cache::forget('home.statistik');
        foreach (['Teknik Komputer dan Jaringan', 'Teknik Jaringan Komputer dan Telekomunikasi'] as $nama) {
            $jurusan = Jurusan::factory()->create(['nama' => $nama, 'kelompok' => 'TJKT']);
            Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $jurusan->jurusan_id]);
        }

        $this->assertSame(1, app(DataBeranda::class)->statistik()['program']);
        $this->get($this->urlBeranda())
            ->assertSeeInOrder(['Program keahlian</dt>', '>1</dd>'], false)
            ->assertSee('Teknik Otomotif');
    }

    public function test_kontak_tampilan_mengalahkan_data_dapodik(): void
    {
        $this->buatSekolah();
        Pengaturan::simpan([Pengaturan::TELEPON => '(0561) 765-432', Pengaturan::EMAIL => 'humas@smkn7ptk.sch.id']);

        $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('(0561) 765-432')
            ->assertSee('tel:0561765432', false)
            ->assertSee('mailto:humas@smkn7ptk.sch.id', false)
            ->assertDontSee('(0561) 123456')
            ->assertDontSee('sekolah@contoh.sch.id')
            ->assertDontSee('wa.me', false);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function contohNomorWhatsapp(): array
    {
        return [
            'awalan 08' => ['0812-3456-7890', '6281234567890'],
            'awalan +62' => ['+62 812 3456 7890', '6281234567890'],
            'awalan 62' => ['62812-3456-7890', '6281234567890'],
        ];
    }

    #[DataProvider('contohNomorWhatsapp')]
    public function test_tautan_whatsapp_dari_berbagai_format_nomor(string $nomor, string $nomorWa): void
    {
        Pengaturan::simpan([Pengaturan::WHATSAPP => $nomor, Pengaturan::LABEL_WHATSAPP => 'Info <b>SPMB</b>']);
        $tautan = 'https://wa.me/'.$nomorWa.'?text='.rawurlencode('Halo, saya ingin bertanya tentang '.Pengaturan::ambil(Pengaturan::NAMA_SEKOLAH).'.');

        $html = $this->get($this->urlBeranda())
            ->assertOk()
            ->assertSee('id="kontak"', false)
            ->assertSee('Chat Info &lt;b&gt;SPMB&lt;/b&gt;', false)
            ->assertSee('WhatsApp Info &lt;b&gt;SPMB&lt;/b&gt;', false)
            ->assertDontSee('Info <b>SPMB</b>', false)
            ->getContent();

        $this->assertSame(3, substr_count($html, 'href="'.e($tautan).'"'));
    }

    public function test_nomor_whatsapp_luar_negeri_tidak_ditampilkan(): void
    {
        Pengaturan::simpan([Pengaturan::WHATSAPP => '+1 202 555 0100']);

        $this->get($this->urlBeranda())->assertOk()->assertDontSee('wa.me', false);
    }

    public function test_tombol_peta_memakai_lokasi_peta_lalu_koordinat_dapodik(): void
    {
        $this->get($this->urlBeranda())->assertOk()->assertDontSee('Buka di Google Maps');

        $this->buatSekolah();
        $this->get($this->urlBeranda())
            ->assertSee('href="https://www.google.com/maps?q=-0.0263,109.3425"', false);

        Pengaturan::simpan([Pengaturan::PETA => 'https://maps.app.goo.gl/AbCd1234XyZ']);
        $this->get($this->urlBeranda())
            ->assertSee('href="https://maps.app.goo.gl/AbCd1234XyZ"', false)
            ->assertDontSee('maps?q=-0.0263', false);

        Pengaturan::simpan([Pengaturan::PETA => '-0.048645, 109.3735017']);
        $this->get($this->urlBeranda())
            ->assertSee('href="https://www.google.com/maps?q=-0.048645,109.3735017"', false);

        // Nilai tersimpan yang tidak sah (mis. diubah langsung di database) diabaikan.
        Pengaturan::simpan([Pengaturan::PETA => 'javascript:alert(1)']);
        $this->get($this->urlBeranda())
            ->assertDontSee('javascript:alert(1)', false)
            ->assertSee('href="https://www.google.com/maps?q=-0.0263,109.3425"', false);
    }
}
