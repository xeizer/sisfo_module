<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Administrasi\Services\PembuatPdf;
use App\Modules\Administrasi\Services\SusunanGuru;
use App\Modules\Master\Models\Gtk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KodeGuruTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'admin::master.gtk';

    private function admin(): User
    {
        return User::factory()->create()->assignRole(Peran::Admin->value);
    }

    public function test_admin_bisa_menyimpan_dan_menghapus_kode_guru(): void
    {
        $gtk = Gtk::factory()->create();

        $komponen = Livewire::actingAs($this->admin())
            ->test(self::HALAMAN)
            ->call('buka', $gtk->ptk_id)
            ->set('kodeGuru', '  tkj-03 ')
            ->call('simpanKodeGuru')
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Kode guru tkj-03 disimpan.');

        $this->assertSame('tkj-03', $gtk->fresh()->kode_guru, 'Format bebas: disimpan seperti diketik, hanya spasi tepi yang dibuang.');

        $komponen->set('kodeGuru', '')->call('simpanKodeGuru')->assertDispatched('toast', pesan: 'Kode guru dihapus.');
        $this->assertNull($gtk->fresh()->kode_guru);
    }

    public function test_kode_harus_unik_di_antara_gtk_aktif_tanpa_membedakan_huruf(): void
    {
        Gtk::factory()->create(['nama' => 'Budi Santoso', 'gelar_depan' => null, 'gelar_belakang' => null, 'kode_guru' => 'A7']);
        Gtk::factory()->create(['kode_guru' => 'B1', 'aktif' => false]);
        $gtk = Gtk::factory()->create();

        $komponen = Livewire::actingAs($this->admin())
            ->test(self::HALAMAN)
            ->call('buka', $gtk->ptk_id)
            ->set('kodeGuru', 'a7')
            ->call('simpanKodeGuru')
            ->assertHasErrors('kodeGuru')
            ->assertSee('Kode guru sudah dipakai oleh Budi Santoso.');
        $this->assertNull($gtk->fresh()->kode_guru);

        $komponen->set('kodeGuru', 'B1')->call('simpanKodeGuru')->assertHasNoErrors();
        $this->assertSame('B1', $gtk->fresh()->kode_guru, 'Kode milik GTK nonaktif boleh dipakai ulang.');

        $komponen->set('kodeGuru', str_repeat('x', 21))->call('simpanKodeGuru')->assertHasErrors(['kodeGuru' => 'max']);
    }

    public function test_menyimpan_kode_sendiri_tanpa_perubahan_tidak_bentrok(): void
    {
        $gtk = Gtk::factory()->create(['kode_guru' => 'K1']);

        Livewire::actingAs($this->admin())
            ->test(self::HALAMAN)
            ->call('buka', $gtk->ptk_id)
            ->assertSet('kodeGuru', 'K1')
            ->call('simpanKodeGuru')
            ->assertHasNoErrors();
    }

    public function test_pengguna_hanya_lihat_tidak_bisa_mengubah_kode(): void
    {
        Role::findOrCreate('pengamat', 'web')->givePermissionTo([IzinAdmin::AksesAdmin->value, IzinAdmin::LihatMaster->value]);
        $gtk = Gtk::factory()->create(['kode_guru' => 'K1']);

        Livewire::actingAs(User::factory()->create()->assignRole('pengamat'))
            ->test(self::HALAMAN)
            ->call('buka', $gtk->ptk_id)
            ->assertDontSee('Simpan kode')
            ->set('kodeGuru', 'K2')
            ->call('simpanKodeGuru')
            ->assertForbidden();

        $this->assertSame('K1', $gtk->fresh()->kode_guru);
    }

    public function test_pencarian_dan_kolom_kode_di_daftar(): void
    {
        Gtk::factory()->create(['nama' => 'Guru Berkode', 'kode_guru' => 'ZX9']);
        Gtk::factory()->create(['nama' => 'Guru Lain', 'kode_guru' => 'Q1']);

        Livewire::actingAs($this->admin())
            ->test(self::HALAMAN)
            ->set('cari', 'zx9')
            ->assertSee('Guru Berkode')
            ->assertSee('ZX9')
            ->assertDontSee('Guru Lain');
    }

    public function test_daftar_kode_urut_alami_dan_hanya_gtk_aktif_berkode(): void
    {
        Gtk::factory()->create(['nama' => 'Sepuluh', 'gelar_depan' => null, 'gelar_belakang' => null, 'kode_guru' => '10']);
        Gtk::factory()->create(['nama' => 'Dua', 'gelar_depan' => null, 'gelar_belakang' => null, 'kode_guru' => '2', 'nip' => '198006072008021001', 'jabatan_ptk' => 'Guru TIK']);
        Gtk::factory()->create(['nama' => 'Huruf', 'gelar_depan' => null, 'gelar_belakang' => null, 'kode_guru' => 'a1']);
        Gtk::factory()->create(['nama' => 'Tanpa Kode', 'kode_guru' => null]);
        Gtk::factory()->create(['nama' => 'Nonaktif', 'kode_guru' => '1', 'aktif' => false]);

        $daftar = app(SusunanGuru::class)->daftarKode();
        $this->assertSame(['2', '10', 'a1'], array_column($daftar, 'kode'));
        $this->assertSame(['kode' => '2', 'nama' => 'Dua', 'nip' => '19800607 200802 1 001', 'jabatan' => 'Guru TIK'], $daftar[0]);
    }

    public function test_pdf_daftar_kode_guru_tegak_dan_ditandatangani_waka_kurikulum(): void
    {
        config(['laravel-pdf.driver' => 'cloudflare', 'laravel-pdf.cloudflare.api_token' => 'token-uji', 'laravel-pdf.cloudflare.account_id' => 'akun-uji']);
        Http::preventStrayRequests();
        Http::fake(['api.cloudflare.com/*' => Http::response('%PDF-palsu', 200)]);
        $waka = Gtk::factory()->create(['nama' => 'Juni Yardi', 'gelar_depan' => null, 'gelar_belakang' => 'S.Pd']);
        PenandaTangan::query()->where('kode', 'waka-kurikulum')->update(['ptk_id' => $waka->ptk_id]);
        Gtk::factory()->create(['nama' => 'Guru Satu', 'gelar_depan' => null, 'gelar_belakang' => null, 'kode_guru' => '01']);

        $html = app(PembuatPdf::class)->html(DokumenCetak::DaftarKodeGuru);
        $this->assertStringContainsString('DAFTAR KODE GURU', $html);
        $this->assertStringContainsString('size: A4 portrait', $html);
        $this->assertStringContainsString('<b>01</b>', $html);
        $this->assertStringContainsString('<b>Juni Yardi, S.Pd</b>', $html);

        Livewire::actingAs(User::factory()->create()->assignRole(Peran::TataUsaha->value))
            ->test('administrasi::beranda')
            ->call('cetak', DokumenCetak::DaftarKodeGuru->value)
            ->assertFileDownloaded('daftar-kode-guru.pdf');

        Http::assertSent(fn (Request $request): bool => ($request['pdfOptions']['landscape'] ?? false) === false && str_contains($request['html'], 'Guru Satu'));
    }
}
