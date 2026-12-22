<?php

namespace Tests\Feature\Admin;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProfilSekolahTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create()->assignRole(Peran::Admin->value);
    }

    private function urlBeranda(): string
    {
        return 'http://'.config('sisfo.domain').'/';
    }

    public function test_hak_akses_halaman_profil_sekolah(): void
    {
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $hanyaAksesAdmin = User::factory()->create()->assignRole('hanya-admin');
        $url = route('admin.profil-sekolah');

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($hanyaAksesAdmin)->get($url)->assertForbidden();
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Profil Sekolah')->assertSee('data-toast', false);
        $this->actingAs(User::factory()->superAdmin()->create())->get($url)->assertOk();

        $this->actingAs($hanyaAksesAdmin)->get(route('admin.beranda'))->assertDontSee($url, false);
        $this->actingAs($this->admin())->get(route('admin.beranda'))->assertSee($url, false);
    }

    public function test_tanpa_izin_tidak_bisa_menyimpan_lewat_komponen(): void
    {
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);

        Livewire::actingAs(User::factory()->create()->assignRole('hanya-admin'))
            ->test('admin::profil-sekolah')
            ->assertForbidden();

        $this->assertNull(Pengaturan::ambil(Pengaturan::TAGLINE));
    }

    public function test_simpan_bagian_umum_dan_tampil_di_halaman_publik(): void
    {
        Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah')
            ->set('tagline', '  Cerdas, terampil, berkarakter  ')
            ->set('alamatTampilan', 'Jl. Tanjung Raya 2, Pontianak')
            ->set('mediaSosial.instagram', 'https://instagram.com/smkn7')
            ->call('simpanUmum')
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Bagian umum disimpan.');

        $this->assertSame('Cerdas, terampil, berkarakter', Pengaturan::ambil(Pengaturan::TAGLINE));

        $this->get($this->urlBeranda())
            ->assertSee('Cerdas, terampil, berkarakter')
            ->assertSee('Jl. Tanjung Raya 2, Pontianak')
            ->assertSee('https://instagram.com/smkn7', false);
    }

    public function test_tautan_media_sosial_wajib_https(): void
    {
        foreach (['http://instagram.com/smkn7', 'javascript:alert(1)', 'instagram.com/smkn7'] as $tautan) {
            Livewire::actingAs($this->admin())
                ->test('admin::profil-sekolah')
                ->set('mediaSosial.instagram', $tautan)
                ->call('simpanUmum')
                ->assertHasErrors('mediaSosial.instagram');
        }

        $this->assertNull(Pengaturan::ambil('profil.instagram'));
    }

    public function test_unggah_foto_hero_mengganti_dan_menghapus_foto_lama(): void
    {
        Storage::fake('public');
        $komponen = Livewire::actingAs($this->admin())->test('admin::profil-sekolah');

        $komponen->set('fotoHero', UploadedFile::fake()->image('hero-asli.jpg', 1200, 600))
            ->call('simpanUmum')
            ->assertHasNoErrors();
        $jalurLama = Pengaturan::semua()[Pengaturan::FOTO_HERO];

        $this->assertStringStartsWith('profil/', $jalurLama);
        $this->assertStringNotContainsString('hero-asli', $jalurLama);
        Storage::disk('public')->assertExists($jalurLama);

        $komponen->set('fotoHero', UploadedFile::fake()->image('hero-baru.png', 1600, 800))
            ->call('simpanUmum')
            ->assertHasNoErrors();
        $jalurBaru = Pengaturan::semua()[Pengaturan::FOTO_HERO];

        $this->assertNotSame($jalurLama, $jalurBaru);
        Storage::disk('public')->assertMissing($jalurLama);
        Storage::disk('public')->assertExists($jalurBaru);

        $komponen->call('hapusFoto', 'hero')->assertDispatched('toast', pesan: 'Foto dihapus.');

        Storage::disk('public')->assertMissing($jalurBaru);
        $this->assertNull(Pengaturan::ambil(Pengaturan::FOTO_HERO));
    }

    public function test_foto_hero_tampil_di_halaman_publik(): void
    {
        Storage::fake('public');

        Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah')
            ->set('fotoHero', UploadedFile::fake()->image('hero.jpg', 1200, 600))
            ->call('simpanUmum')
            ->assertHasNoErrors();

        $this->get($this->urlBeranda())
            ->assertSee('storage/'.Pengaturan::ambil(Pengaturan::FOTO_HERO), false)
            ->assertSee('property="og:image" content="'.asset('storage/'.Pengaturan::ambil(Pengaturan::FOTO_HERO)).'"', false);
    }

    public function test_foto_yang_tidak_sah_ditolak(): void
    {
        Storage::fake('public');
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        foreach ([
            $svg,
            UploadedFile::fake()->image('besar.jpg', 1200, 600)->size(3000),
            UploadedFile::fake()->image('kecil.jpg', 300, 200),
            UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ] as $berkas) {
            Livewire::actingAs($this->admin())
                ->test('admin::profil-sekolah')
                ->set('fotoHero', $berkas)
                ->call('simpanUmum')
                ->assertHasErrors('fotoHero');
        }

        $this->assertNull(Pengaturan::ambil(Pengaturan::FOTO_HERO));
        $this->assertSame([], Storage::disk('public')->allFiles('profil'));
    }

    public function test_simpan_sambutan_dan_visi_misi_tujuan(): void
    {
        Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah', ['tab' => 'sambutan'])
            ->set('sambutan', "Paragraf satu.\r\nParagraf dua.")
            ->call('simpanSambutan')
            ->assertHasNoErrors()
            ->call('pilihTab', 'arah')
            ->set('visi', 'Menjadi sekolah unggulan.')
            ->set('misi', "Misi satu\nMisi dua")
            ->set('tujuan', '')
            ->call('simpanArah')
            ->assertHasNoErrors();

        $this->assertSame("Paragraf satu.\nParagraf dua.", Pengaturan::ambil(Pengaturan::SAMBUTAN));
        $this->assertNull(Pengaturan::ambil(Pengaturan::TUJUAN));

        $this->get($this->urlBeranda())
            ->assertSeeInOrder(['Paragraf satu.', 'Paragraf dua.', 'Menjadi sekolah unggulan.', 'Misi satu', 'Misi dua'])
            ->assertDontSee('>Tujuan<', false);
    }

    public function test_program_keahlian_hanya_menerima_kunci_yang_ada(): void
    {
        Storage::fake('public');
        $semester = Semester::factory()->aktif()->create();
        $jurusan = Jurusan::factory()->create(['nama' => 'Rekayasa Perangkat Lunak', 'kelompok' => 'PPLG']);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $jurusan->jurusan_id]);

        $komponen = Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah', ['tab' => 'program'])
            ->assertSet('program.0.kunci', 'PPLG')
            ->set('program.0.nama', 'Pengembangan Perangkat Lunak dan Gim')
            ->set('program.0.deskripsi', 'Membuat aplikasi dan gim.')
            ->set('fotoProgram.0', UploadedFile::fake()->image('pplg.jpg', 800, 400))
            ->set('program.1', ['kunci' => 'PALSU', 'nama' => 'Jurusan Palsu', 'deskripsi' => ''])
            ->call('simpanProgram')
            ->assertHasNoErrors();

        $tersimpan = json_decode(Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true);

        $this->assertSame(['PPLG'], array_keys($tersimpan));
        Storage::disk('public')->assertExists($tersimpan['PPLG']['foto']);

        $komponen->call('hapusFotoProgram', 0)->assertDispatched('toast', pesan: 'Foto program keahlian dihapus.');

        Storage::disk('public')->assertMissing($tersimpan['PPLG']['foto']);
        $this->assertNull(json_decode(Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true)['PPLG']['foto']);

        $this->get($this->urlBeranda())
            ->assertSee('Pengembangan Perangkat Lunak dan Gim')
            ->assertSee('Membuat aplikasi dan gim.')
            ->assertDontSee('Jurusan Palsu');
    }

    private function buatProgram(string $kelompok = 'PPLG'): void
    {
        $semester = Semester::factory()->aktif()->create();
        $jurusan = Jurusan::factory()->create(['kelompok' => $kelompok]);
        Rombel::factory()->create(['semester_id' => $semester->semester_id, 'jurusan_id' => $jurusan->jurusan_id]);
    }

    public function test_logo_program_keahlian_diunggah_diganti_dan_dihapus(): void
    {
        Storage::fake('public');
        $this->buatProgram();

        $komponen = Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah', ['tab' => 'program'])
            ->set('logoProgram.0', UploadedFile::fake()->image('logo-pplg.png', 300, 300))
            ->call('simpanProgram')
            ->assertHasNoErrors();
        $logoLama = json_decode(Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true)['PPLG']['logo'];

        $this->assertStringStartsWith('profil/', $logoLama);
        Storage::disk('public')->assertExists($logoLama);

        $komponen->set('logoProgram.0', UploadedFile::fake()->image('logo-baru.webp', 200, 200))
            ->call('simpanProgram')
            ->assertHasNoErrors();
        $logoBaru = json_decode(Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true)['PPLG']['logo'];

        Storage::disk('public')->assertMissing($logoLama);
        Storage::disk('public')->assertExists($logoBaru);

        $komponen->call('hapusLogoProgram', 0)->assertDispatched('toast', pesan: 'Logo program keahlian dihapus.');

        Storage::disk('public')->assertMissing($logoBaru);
        $this->assertNull(json_decode(Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true)['PPLG']['logo']);
    }

    public function test_logo_yang_tidak_sah_ditolak(): void
    {
        Storage::fake('public');
        $this->buatProgram();

        foreach ([
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->image('besar.png', 400, 400)->size(1500),
            UploadedFile::fake()->image('kecil.png', 60, 60),
        ] as $berkas) {
            Livewire::actingAs($this->admin())
                ->test('admin::profil-sekolah', ['tab' => 'program'])
                ->set('logoProgram.0', $berkas)
                ->call('simpanProgram')
                ->assertHasErrors('logoProgram.0');
        }

        $this->assertSame([], Storage::disk('public')->allFiles('profil'));
    }

    public function test_galeri_tambah_keterangan_geser_dan_hapus(): void
    {
        Storage::fake('public');

        $komponen = Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah', ['tab' => 'galeri'])
            ->assertSee('Belum ada foto di galeri.')
            ->set('fotoGaleri', [
                UploadedFile::fake()->image('a.jpg', 680, 510),
                UploadedFile::fake()->image('b.webp', 680, 382),
                UploadedFile::fake()->image('c.png', 800, 600),
            ])
            ->call('tambahGaleri')
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Foto galeri ditambahkan.');

        $galeri = fn (): array => json_decode((string) Pengaturan::ambil(Pengaturan::GALERI), true) ?? [];
        [$a, $b, $c] = array_column($galeri(), 'foto');

        foreach ([$a, $b, $c] as $jalur) {
            $this->assertStringStartsWith('profil/', $jalur);
            Storage::disk('public')->assertExists($jalur);
        }

        $komponen->set('keteranganGaleri.0', 'Gerbang depan')
            ->set('keteranganGaleri.2', '  Upacara  ')
            ->call('simpanKeteranganGaleri')
            ->assertHasNoErrors();

        $this->assertSame(['Gerbang depan', null, 'Upacara'], array_column($galeri(), 'keterangan'));

        $komponen->call('geserGaleri', 2, -1)->assertDispatched('toast', pesan: 'Urutan galeri diubah.');
        $this->assertSame([$a, $c, $b], array_column($galeri(), 'foto'));
        $komponen->assertSet('keteranganGaleri', ['Gerbang depan', 'Upacara', '']);

        $komponen->call('geserGaleri', 0, -1)->assertNotDispatched('toast')
            ->call('geserGaleri', 2, 1)->assertNotDispatched('toast');
        $this->assertSame([$a, $c, $b], array_column($galeri(), 'foto'));

        $komponen->call('hapusGaleri', 0)->assertDispatched('toast', pesan: 'Foto galeri dihapus.');

        Storage::disk('public')->assertMissing($a);
        $this->assertSame([$c, $b], array_column($galeri(), 'foto'));
        $komponen->assertSet('keteranganGaleri', ['Upacara', '']);

        $komponen->call('hapusGaleri', 99);
        $this->assertCount(2, $galeri());
    }

    public function test_galeri_dibatasi_dan_foto_tidak_sah_ditolak(): void
    {
        Storage::fake('public');
        Pengaturan::simpan([Pengaturan::GALERI => json_encode(array_map(
            fn (int $nomor): array => ['foto' => 'profil/lama-'.$nomor.'.jpg', 'keterangan' => null],
            range(1, Pengaturan::BATAS_GALERI - 1),
        ))]);

        Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah', ['tab' => 'galeri'])
            ->set('fotoGaleri', [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600)])
            ->call('tambahGaleri')
            ->assertHasErrors('fotoGaleri')
            ->set('fotoGaleri', [])
            ->set('fotoGaleri', [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')])
            ->call('tambahGaleri')
            ->assertHasErrors('fotoGaleri.0')
            ->set('fotoGaleri', [])
            ->set('fotoGaleri', [UploadedFile::fake()->image('kecil.jpg', 400, 200)])
            ->call('tambahGaleri')
            ->assertHasErrors('fotoGaleri.0')
            ->set('fotoGaleri', [])
            ->set('fotoGaleri', [UploadedFile::fake()->image('pas.jpg', 800, 600)])
            ->call('tambahGaleri')
            ->assertHasNoErrors()
            ->assertSee('Galeri sudah penuh.');

        $this->assertCount(Pengaturan::BATAS_GALERI, json_decode(Pengaturan::ambil(Pengaturan::GALERI), true));
        $this->assertCount(1, Storage::disk('public')->allFiles('profil'));
    }

    public function test_tanpa_izin_tidak_bisa_mengubah_galeri(): void
    {
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);

        Livewire::actingAs(User::factory()->create()->assignRole('hanya-admin'))
            ->test('admin::profil-sekolah', ['tab' => 'galeri'])
            ->assertForbidden();
    }

    public function test_simpan_kontak_tampilan_dan_kosongkan_kembali(): void
    {
        $komponen = Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah')
            ->set('telepon', '(0561) 765-432')
            ->set('whatsapp', '0812-3456-7890')
            ->set('labelWhatsapp', 'Humas')
            ->set('emailTampilan', 'humas@smkn7ptk.sch.id')
            ->call('simpanUmum')
            ->assertHasNoErrors();

        $this->assertSame('(0561) 765-432', Pengaturan::ambil(Pengaturan::TELEPON));
        $this->assertSame('0812-3456-7890', Pengaturan::ambil(Pengaturan::WHATSAPP));
        $this->assertSame('Humas', Pengaturan::ambil(Pengaturan::LABEL_WHATSAPP));
        $this->assertSame('humas@smkn7ptk.sch.id', Pengaturan::ambil(Pengaturan::EMAIL));

        $komponen->set('telepon', '')->set('whatsapp', ' ')->set('labelWhatsapp', '')->set('emailTampilan', '')
            ->call('simpanUmum')
            ->assertHasNoErrors();

        foreach ([Pengaturan::TELEPON, Pengaturan::WHATSAPP, Pengaturan::LABEL_WHATSAPP, Pengaturan::EMAIL] as $kunci) {
            $this->assertNull(Pengaturan::ambil($kunci));
        }
    }

    public function test_kontak_tampilan_yang_tidak_sah_ditolak(): void
    {
        foreach ([
            ['telepon', '0812abc456789'],
            ['telepon', '12-34'],
            ['whatsapp', '<script>08123456789'],
            ['whatsapp', '0812 34'],
            ['whatsapp', '081234567890123456789'],
            ['emailTampilan', 'bukan-email'],
            ['labelWhatsapp', str_repeat('a', 41)],
        ] as [$isian, $nilai]) {
            Livewire::actingAs($this->admin())
                ->test('admin::profil-sekolah')
                ->set($isian, $nilai)
                ->call('simpanUmum')
                ->assertHasErrors($isian);
        }

        $this->assertNull(Pengaturan::ambil(Pengaturan::WHATSAPP));
    }

    public function test_lokasi_peta_menerima_link_google_maps_dan_koordinat(): void
    {
        foreach ([
            'https://maps.app.goo.gl/AbCd1234XyZ',
            'https://www.google.com/maps/place/SMK+Negeri+7+Pontianak/@-0.04,109.37,17z',
            'https://goo.gl/maps/AbCd1234',
            '-0.048645, 109.3735017',
        ] as $nilai) {
            Livewire::actingAs($this->admin())
                ->test('admin::profil-sekolah')
                ->set('lokasiPeta', $nilai)
                ->call('simpanUmum')
                ->assertHasNoErrors();

            $this->assertSame($nilai, Pengaturan::ambil(Pengaturan::PETA));
        }

        Livewire::actingAs($this->admin())
            ->test('admin::profil-sekolah')
            ->set('lokasiPeta', '')
            ->call('simpanUmum')
            ->assertHasNoErrors();

        $this->assertNull(Pengaturan::ambil(Pengaturan::PETA));
    }

    public function test_lokasi_peta_yang_tidak_sah_ditolak(): void
    {
        foreach ([
            'http://maps.app.goo.gl/AbCd1234',
            'https://evil.com/maps',
            'https://google.com.evil.com/maps',
            'https://www.google.com/search?q=smkn7',
            'https://goo.gl/AbCd1234',
            'https://user:rahasia@www.google.com/maps',
            'https://www.google.com:8443/maps',
            'javascript:alert(1)',
            '-95.1, 109.37',
            '-0.04, 190',
            '0, 0',
            'Jl. Tanjung Raya 2',
        ] as $nilai) {
            Livewire::actingAs($this->admin())
                ->test('admin::profil-sekolah')
                ->set('lokasiPeta', $nilai)
                ->call('simpanUmum')
                ->assertHasErrors('lokasiPeta');
        }

        $this->assertNull(Pengaturan::ambil(Pengaturan::PETA));
    }
}
