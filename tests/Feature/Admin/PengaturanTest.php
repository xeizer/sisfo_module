<?php

namespace Tests\Feature\Admin;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\Semester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PengaturanTest extends TestCase
{
    use RefreshDatabase;

    private const string KOMPONEN = 'admin::pengaturan';

    private function masukSebagaiSuperAdmin(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_hanya_super_admin_yang_bisa_membuka_pengaturan(): void
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);

        $this->actingAs($admin)->get('http://admin.sisfo.test/pengaturan')->assertForbidden();
        $this->actingAs($admin)->get('http://admin.sisfo.test/')->assertDontSee('href="'.route('admin.pengaturan').'"', false);
        Livewire::test(self::KOMPONEN)->assertForbidden();

        $this->masukSebagaiSuperAdmin();
        $this->get('http://admin.sisfo.test/pengaturan')->assertOk()->assertSee('Koneksi Dapodik');
        $this->get('http://admin.sisfo.test/')->assertSee('href="'.route('admin.pengaturan').'"', false);
    }

    public function test_simpan_identitas_mengubah_judul_dan_sidebar(): void
    {
        $this->masukSebagaiSuperAdmin();

        Livewire::test(self::KOMPONEN)
            ->set('namaAplikasi', 'Simak')
            ->set('namaSekolah', 'SMK Contoh')
            ->call('simpanIdentitas')
            ->assertHasNoErrors()
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'Identitas aplikasi tersimpan'));

        $this->get('http://admin.sisfo.test/')
            ->assertSee('<title>Beranda Admin · Simak SMK Contoh</title>', false)
            ->assertSee('SMK Contoh');

        Livewire::test(self::KOMPONEN)
            ->set('namaAplikasi', '')
            ->call('simpanIdentitas')
            ->assertHasErrors(['namaAplikasi' => 'required']);
    }

    public function test_unggah_logo_tersimpan_dan_logo_lama_terhapus(): void
    {
        Storage::fake('public');
        $this->masukSebagaiSuperAdmin();

        Livewire::test(self::KOMPONEN)
            ->set('logo', UploadedFile::fake()->image('logo-asli.png', 256, 256))
            ->call('simpanLogo')
            ->assertHasNoErrors();

        $logoPertama = Pengaturan::semua()[Pengaturan::LOGO];
        Storage::disk('public')->assertExists($logoPertama);
        $this->assertStringStartsWith('identitas/', $logoPertama);
        $this->assertStringNotContainsString('logo-asli', $logoPertama, 'Nama file harus dibuat server.');
        $this->assertSame(asset('storage/'.$logoPertama), Pengaturan::urlLogo());

        Livewire::test(self::KOMPONEN)
            ->set('logo', UploadedFile::fake()->image('baru.jpg', 300, 300))
            ->call('simpanLogo');

        Storage::disk('public')->assertMissing($logoPertama);

        Livewire::test(self::KOMPONEN)->call('pakaiLogoBawaan');
        $this->assertSame(asset('images/logo.png'), Pengaturan::urlLogo());
        $this->assertSame([], Storage::disk('public')->allFiles('identitas'));
    }

    public function test_logo_svg_kebesaran_atau_kekecilan_ditolak(): void
    {
        Storage::fake('public');
        $this->masukSebagaiSuperAdmin();

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        foreach ([
            $svg,
            UploadedFile::fake()->image('besar.png', 512, 512)->size(2048),
            UploadedFile::fake()->image('kecil.png', 64, 64),
        ] as $berkas) {
            Livewire::test(self::KOMPONEN)->set('logo', $berkas)->call('simpanLogo')->assertHasErrors('logo');
        }

        $this->assertArrayNotHasKey(Pengaturan::LOGO, Pengaturan::semua());
    }

    public function test_simpan_koneksi_tanpa_token_tidak_menimpa_token_lama_dan_token_tidak_tampil(): void
    {
        $this->masukSebagaiSuperAdmin();
        KoneksiDapodik::create(['alamat_ip' => '10.0.0.5', 'port' => 5774, 'npsn' => '12345678', 'token' => 'token-rahasia-lama']);

        Livewire::test(self::KOMPONEN, ['tab' => 'koneksi'])
            ->assertSet('alamatIp', '10.0.0.5')
            ->assertSet('token', '')
            ->assertDontSee('token-rahasia-lama')
            ->set('alamatIp', '10.0.0.9')
            ->call('simpanKoneksi')
            ->assertHasNoErrors()
            ->assertDontSee('token-rahasia-lama');

        $koneksi = KoneksiDapodik::sole();
        $this->assertSame('10.0.0.9', $koneksi->alamat_ip);
        $this->assertSame('token-rahasia-lama', $koneksi->token);

        Livewire::test(self::KOMPONEN)
            ->set('alamatIp', 'bukan-ip')
            ->set('npsn', '123')
            ->set('port', '70000')
            ->call('simpanKoneksi')
            ->assertHasErrors(['alamatIp', 'npsn', 'port']);
    }

    public function test_koneksi_baru_wajib_token(): void
    {
        $this->masukSebagaiSuperAdmin();

        Livewire::test(self::KOMPONEN)
            ->set('alamatIp', '10.0.0.5')
            ->set('npsn', '12345678')
            ->call('simpanKoneksi')
            ->assertHasErrors(['token' => 'required']);

        $this->assertSame(0, KoneksiDapodik::count());
    }

    public function test_tes_koneksi_berhasil_npsn_beda_dan_gagal_terhubung(): void
    {
        $this->masukSebagaiSuperAdmin();
        KoneksiDapodik::create(['alamat_ip' => '10.0.0.5', 'port' => 5774, 'npsn' => '12345678', 'token' => 'token-lama']);

        $npsnDapodik = '12345678';
        $mati = false;
        Http::fake(function (Request $request) use (&$npsnDapodik, &$mati) {
            if ($mati) {
                return (Http::failedConnection())($request);
            }

            return Http::response(['rows' => ['sekolah_id' => 's-1', 'nama' => 'SMKN Contoh', 'npsn' => $npsnDapodik]]);
        });

        Livewire::test(self::KOMPONEN, ['tab' => 'koneksi'])
            ->call('tesKoneksi')
            ->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'Terhubung ke Dapodik: SMKN Contoh'));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer token-lama')
            && str_starts_with($request->url(), 'http://10.0.0.5:5774/WebService/getSekolah'));

        $npsnDapodik = '99999999';
        Livewire::test(self::KOMPONEN, ['tab' => 'koneksi'])->call('tesKoneksi')->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'tidak sama') && ($data['jenis'] ?? null) === 'gagal');

        $mati = true;
        Livewire::test(self::KOMPONEN, ['tab' => 'koneksi'])->call('tesKoneksi')->assertDispatched('toast', fn (string $nama, array $data): bool => str_contains($data['pesan'], 'tidak bisa dihubungi') && ($data['jenis'] ?? null) === 'gagal');

        $this->assertSame('10.0.0.5', KoneksiDapodik::sole()->alamat_ip, 'Tes koneksi tidak boleh menyimpan.');
    }

    public function test_semester_aktif_bisa_diganti_dan_selalu_satu(): void
    {
        $this->masukSebagaiSuperAdmin();
        $lama = Semester::factory()->create(['semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'semester' => 2, 'aktif' => false]);
        $baru = Semester::factory()->create(['semester_id' => '20261', 'tahun_ajaran' => '2026/2027', 'semester' => 1, 'aktif' => true]);

        Livewire::test(self::KOMPONEN, ['tab' => 'semester'])
            ->assertSet('semesterPilihan', '20261')
            ->assertSee('2025/2026 Genap')
            ->set('semesterPilihan', '20252')
            ->call('simpanSemester')
            ->assertHasNoErrors();

        $this->assertTrue($lama->fresh()->aktif);
        $this->assertFalse($baru->fresh()->aktif);
        $this->assertSame(1, Semester::query()->where('aktif', true)->count());

        Livewire::test(self::KOMPONEN)->set('semesterPilihan', '19991')->call('simpanSemester')->assertHasErrors('semesterPilihan');
        $this->assertTrue($lama->fresh()->aktif);
    }
}
