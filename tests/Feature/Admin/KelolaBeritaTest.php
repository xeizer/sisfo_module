<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Admin\Models\Berita;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KelolaBeritaTest extends TestCase
{
    use RefreshDatabase;

    private const string DAFTAR = 'admin::informasi.berita';

    private const string FORM = 'admin::informasi.berita-form';

    private function pengelola(Peran $peran = Peran::Admin): User
    {
        return User::factory()->create()->assignRole($peran->value);
    }

    public function test_hak_akses_halaman_berita(): void
    {
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $hanyaAksesAdmin = User::factory()->create()->assignRole('hanya-admin');
        $berita = Berita::factory()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        foreach ([route('admin.berita'), route('admin.berita.tulis'), route('admin.berita.ubah', $berita)] as $url) {
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
            $this->actingAs($hanyaAksesAdmin)->get($url)->assertForbidden();
            $this->actingAs($this->pengelola())->get($url)->assertOk();
            $this->actingAs($this->pengelola(Peran::TataUsaha))->get($url)->assertOk();
            $this->actingAs($this->pengelola(Peran::WakaHumas))->get($url)->assertOk();
            $this->actingAs($superAdmin)->get($url)->assertOk();
        }

        $this->actingAs($hanyaAksesAdmin)->get(route('admin.beranda'))->assertDontSee(route('admin.berita'), false);
        $this->actingAs($this->pengelola(Peran::WakaHumas))->get(route('admin.beranda'))->assertSee(route('admin.berita'), false);
    }

    public function test_tu_dan_waka_humas_tidak_bisa_membuka_halaman_admin_lain(): void
    {
        foreach ([Peran::TataUsaha, Peran::WakaHumas] as $peran) {
            $pengguna = $this->pengelola($peran);

            $this->actingAs($pengguna)->get(route('admin.beranda'))->assertOk();
            $this->actingAs($pengguna)->get(route('admin.pengguna'))->assertForbidden();
            $this->actingAs($pengguna)->get(route('admin.pengaturan'))->assertForbidden();
            $this->actingAs($pengguna)->get(route('admin.profil-sekolah'))->assertForbidden();
            $this->actingAs($pengguna)->get(route('admin.hak-akses'))->assertForbidden();
        }
    }

    public function test_tanpa_izin_tidak_bisa_menyimpan_atau_menghapus_lewat_komponen(): void
    {
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $tanpaIzin = User::factory()->create()->assignRole('hanya-admin');
        $berita = Berita::factory()->create();

        Livewire::actingAs($tanpaIzin)->test(self::FORM)->assertForbidden();
        Livewire::actingAs($tanpaIzin)->test(self::DAFTAR)->assertForbidden();

        $this->assertDatabaseHas('admin_berita', ['id' => $berita->id]);
        $this->assertSame(1, Berita::query()->count());
    }

    public function test_simpan_draf_lalu_terbitkan(): void
    {
        $penulis = $this->pengelola(Peran::WakaHumas);

        Livewire::actingAs($penulis)
            ->test(self::FORM)
            ->set('judul', 'Siswa Juara LKS Kota')
            ->set('ringkasan', 'Tim PPLG juara satu.')
            ->set('isi', "**Pontianak** — kabar gembira.\n\n## Persiapan\n\n- latihan")
            ->call('simpanDraf')
            ->assertHasNoErrors()
            ->assertRedirect();

        $berita = Berita::query()->sole();
        $this->assertSame('siswa-juara-lks-kota', $berita->slug);
        $this->assertNull($berita->terbit_pada);
        $this->assertSame(Berita::DRAF, $berita->status());
        $this->assertSame($penulis->id, $berita->penulis_id);

        Livewire::actingAs($penulis)
            ->test(self::FORM, ['berita' => $berita])
            ->assertSet('judul', 'Siswa Juara LKS Kota')
            ->call('terbitkan')
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Berita diterbitkan.');

        $this->assertSame(Berita::TERBIT, $berita->refresh()->status());
    }

    public function test_terbit_terjadwal_dari_tanggal_di_masa_depan(): void
    {
        $besok = now(config('sisfo.zona_waktu'))->addDay()->setTime(8, 0);

        Livewire::actingAs($this->pengelola())
            ->test(self::FORM)
            ->set('judul', 'Persiapan Asesmen')
            ->set('isi', 'Isi berita.')
            ->set('terbitPada', $besok->format('Y-m-d\TH:i'))
            ->call('terbitkan')
            ->assertHasNoErrors();

        $berita = Berita::query()->sole();
        $this->assertSame(Berita::TERJADWAL, $berita->status());
        $this->assertTrue($berita->terbit_pada->equalTo($besok));
    }

    public function test_validasi_isian_dan_foto_sampul(): void
    {
        Storage::fake('public');

        $komponen = Livewire::actingAs($this->pengelola())->test(self::FORM);

        $komponen->set('judul', '')->set('isi', '')->call('simpanDraf')
            ->assertHasErrors(['judul' => 'required', 'isi' => 'required']);

        $komponen->set('judul', 'Judul')->set('isi', 'Isi')->set('terbitPada', 'besok')->call('terbitkan')
            ->assertHasErrors(['terbitPada']);

        $komponen->set('terbitPada', '')
            ->set('fotoSampul', UploadedFile::fake()->create('foto.svg', 10, 'image/svg+xml'))
            ->call('simpanDraf')
            ->assertHasErrors(['fotoSampul']);

        $komponen->set('fotoSampul', UploadedFile::fake()->image('kecil.jpg', 300, 200))->call('simpanDraf')
            ->assertHasErrors(['fotoSampul']);

        $komponen->set('fotoSampul', UploadedFile::fake()->image('besar.jpg', 1200, 700)->size(3000))->call('simpanDraf')
            ->assertHasErrors(['fotoSampul']);

        $this->assertSame(0, Berita::query()->count());
    }

    public function test_slug_unik_dan_terkunci_setelah_terbit(): void
    {
        Berita::factory()->create(['judul' => 'Hari Guru', 'slug' => 'hari-guru']);
        $admin = $this->pengelola();

        Livewire::actingAs($admin)->test(self::FORM)
            ->set('judul', 'Hari Guru')->set('isi', 'Isi.')->call('terbitkan');

        $berita = Berita::query()->latest('id')->first();
        $this->assertSame('hari-guru-2', $berita->slug);

        Livewire::actingAs($admin)->test(self::FORM, ['berita' => $berita])
            ->set('judul', 'Hari Guru Nasional 2026')
            ->call('terbitkan')
            ->assertHasNoErrors();

        $this->assertSame('hari-guru-2', $berita->refresh()->slug, 'Slug berita yang sudah terbit tidak boleh berubah.');
        $this->assertSame('Hari Guru Nasional 2026', $berita->judul);

        $draf = Berita::factory()->draf()->create(['judul' => 'Draf Lama', 'slug' => 'draf-lama']);
        Livewire::actingAs($admin)->test(self::FORM, ['berita' => $draf])
            ->set('judul', 'Draf Baru')
            ->call('simpanDraf');

        $this->assertSame('draf-baru', $draf->refresh()->slug, 'Slug draf mengikuti judul.');
    }

    public function test_ganti_foto_sampul_menghapus_berkas_lama_dan_hapus_berita_menghapus_berkas(): void
    {
        Storage::fake('public');
        $admin = $this->pengelola();

        Livewire::actingAs($admin)->test(self::FORM)
            ->set('judul', 'Berita Bergambar')->set('isi', 'Isi.')
            ->set('fotoSampul', UploadedFile::fake()->image('satu.jpg', 1200, 700))
            ->call('terbitkan')
            ->assertHasNoErrors();

        $berita = Berita::query()->sole();
        $fotoLama = $berita->foto_sampul;
        Storage::disk('public')->assertExists($fotoLama);
        $this->assertStringStartsWith('berita/', $fotoLama);
        $this->assertStringNotContainsString('satu', $fotoLama, 'Nama berkas dibuat server, bukan dari nama asli.');

        Livewire::actingAs($admin)->test(self::FORM, ['berita' => $berita])
            ->set('fotoSampul', UploadedFile::fake()->image('dua.jpg', 1200, 700))
            ->call('terbitkan')
            ->assertHasNoErrors();

        $fotoBaru = $berita->refresh()->foto_sampul;
        Storage::disk('public')->assertMissing($fotoLama);
        Storage::disk('public')->assertExists($fotoBaru);

        Livewire::actingAs($admin)->test(self::DAFTAR)
            ->call('hapus', $berita->id)
            ->assertDispatched('toast', pesan: 'Berita "Berita Bergambar" dihapus.');

        $this->assertModelMissing($berita);
        Storage::disk('public')->assertMissing($fotoBaru);
    }

    public function test_daftar_bisa_dicari_dan_disaring_status(): void
    {
        Berita::factory()->create(['judul' => 'Upacara Hari Guru']);
        Berita::factory()->draf()->create(['judul' => 'Draf Kunjungan Industri']);
        Berita::factory()->terjadwal()->create(['judul' => 'Jadwal Asesmen Akhir']);

        $komponen = Livewire::actingAs($this->pengelola())->test(self::DAFTAR);

        $komponen->assertSee('Upacara Hari Guru')->assertSee('Draf Kunjungan Industri')->assertSee('Jadwal Asesmen Akhir');
        $komponen->set('cari', 'upacara')->assertSee('Upacara Hari Guru')->assertDontSee('Draf Kunjungan Industri');
        $komponen->set('cari', '')->set('status', Berita::DRAF)->assertSee('Draf Kunjungan Industri')->assertDontSee('Upacara Hari Guru');
        $komponen->set('status', Berita::TERJADWAL)->assertSee('Jadwal Asesmen Akhir')->assertDontSee('Draf Kunjungan Industri');
    }

    public function test_pratinjau_markdown_membuang_html_dan_link_berbahaya(): void
    {
        Livewire::actingAs($this->pengelola())->test(self::FORM)
            ->set('isi', "**tebal** <script>alert(1)</script>\n\n[klik](javascript:alert(1))")
            ->assertSee('<strong>tebal</strong>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert', false);
    }
}
