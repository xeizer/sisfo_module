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
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Profil Sekolah');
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
            ->assertSee('Bagian umum disimpan.');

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

        $komponen->call('hapusFoto', 'hero')->assertSee('Foto dihapus.');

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

        $komponen->call('hapusFotoProgram', 0)->assertSee('Foto program keahlian dihapus.');

        Storage::disk('public')->assertMissing($tersimpan['PPLG']['foto']);
        $this->assertNull(json_decode(Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true)['PPLG']['foto']);

        $this->get($this->urlBeranda())
            ->assertSee('Pengembangan Perangkat Lunak dan Gim')
            ->assertSee('Membuat aplikasi dan gim.')
            ->assertDontSee('Jurusan Palsu');
    }
}
