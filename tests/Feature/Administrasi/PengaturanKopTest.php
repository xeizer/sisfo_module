<?php

namespace Tests\Feature\Administrasi;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Services\PembuatPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PengaturanKopTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'administrasi::kop-surat';

    private function pengelola(): User
    {
        return User::factory()->create()->assignRole(Peran::TataUsaha->value);
    }

    public function test_kop_bawaan_dipakai_bila_belum_diatur(): void
    {
        $kop = app(PembuatPdf::class)->kop();

        $this->assertSame(array_values(PembuatPdf::KOP_BAWAAN), $kop['baris']);
        $this->assertStringStartsWith('data:image/png;base64,', $kop['logoKiri']);
        $this->assertStringStartsWith('data:image/png;base64,', $kop['logoKanan']);
    }

    public function test_simpan_teks_dan_logo_baru_lalu_dipakai_di_pdf(): void
    {
        Storage::fake('public');

        Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->assertSet('baris', array_values(PembuatPdf::KOP_BAWAAN))
            ->set('baris.1', 'SMK NEGERI 7 PONTIANAK BARU')
            ->set('logoKiri', UploadedFile::fake()->image('../../jahat.png', 200, 200))
            ->call('simpan')
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Kop surat disimpan.');

        $jalur = Pengaturan::ambil(PembuatPdf::KOP_LOGO_KIRI);
        $this->assertStringStartsWith('administrasi/kop/', $jalur);
        $this->assertStringNotContainsString('jahat', $jalur);
        Storage::disk('public')->assertExists($jalur);

        $this->assertStringContainsString('SMK NEGERI 7 PONTIANAK BARU', app(PembuatPdf::class)->html(DokumenCetak::BukuPiket));
    }

    public function test_validasi_teks_wajib_dan_logo_svg_ditolak(): void
    {
        Storage::fake('public');

        Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->set('baris.0', '')
            ->set('baris.2', str_repeat('a', 151))
            ->set('logoKanan', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
            ->call('simpan')
            ->assertHasErrors(['baris.0' => 'required', 'baris.2' => 'max', 'logoKanan']);

        $this->assertNull(Pengaturan::ambil(PembuatPdf::KOP_BARIS_1));
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_hapus_logo_kembali_ke_bawaan_dan_berkas_dihapus(): void
    {
        Storage::fake('public');
        $jalur = UploadedFile::fake()->image('logo.png', 200, 200)->store('administrasi/kop', 'public');
        Pengaturan::simpan([PembuatPdf::KOP_LOGO_KANAN => $jalur]);

        Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->call('hapusLogo', 'kanan')
            ->assertDispatched('toast', pesan: 'Logo dikembalikan ke bawaan.');

        $this->assertNull(Pengaturan::ambil(PembuatPdf::KOP_LOGO_KANAN));
        Storage::disk('public')->assertMissing($jalur);
    }

    public function test_tanpa_izin_pengaturan_tidak_bisa_mengubah_kop(): void
    {
        Role::findOrCreate('hanya-akses', 'web')->givePermissionTo(IzinAdministrasi::AksesAdministrasi->value, IzinAdministrasi::Cetak->value);

        Livewire::actingAs(User::factory()->create()->assignRole('hanya-akses'))
            ->test(self::HALAMAN)
            ->assertForbidden();

        $this->assertNull(Pengaturan::ambil(PembuatPdf::KOP_BARIS_2));
    }
}
