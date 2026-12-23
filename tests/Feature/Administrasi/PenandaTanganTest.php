<?php

namespace Tests\Feature\Administrasi;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Master\Models\Gtk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PenandaTanganTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'administrasi::penanda-tangan';

    private function pengelola(): User
    {
        return User::factory()->create()->assignRole(Peran::TataUsaha->value);
    }

    private function jabatan(string $kode): PenandaTangan
    {
        return PenandaTangan::query()->where('kode', $kode)->firstOrFail();
    }

    public function test_migration_menyediakan_tiga_jabatan_bawaan(): void
    {
        $this->assertSame(
            ['kepala-sekolah', 'waka-kurikulum', 'koordinator-piket'],
            PenandaTangan::query()->orderBy('urutan')->pluck('kode')->all(),
        );
    }

    public function test_memilih_gtk_aktif_sebagai_pejabat(): void
    {
        $gtk = Gtk::factory()->create();
        $waka = $this->jabatan('waka-kurikulum');

        Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->set('pilihan.'.$waka->id, $gtk->ptk_id)
            ->call('simpanPejabat', $waka->id)
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Pejabat Waka Kurikulum disimpan.');

        $this->assertSame($gtk->ptk_id, $waka->fresh()->ptk_id);
    }

    public function test_gtk_tidak_aktif_atau_tidak_ada_ditolak(): void
    {
        $tidakAktif = Gtk::factory()->create(['aktif' => false]);
        $waka = $this->jabatan('waka-kurikulum');

        foreach ([$tidakAktif->ptk_id, 'bukan-ptk'] as $nilai) {
            Livewire::actingAs($this->pengelola())
                ->test(self::HALAMAN)
                ->set('pilihan.'.$waka->id, $nilai)
                ->call('simpanPejabat', $waka->id)
                ->assertHasErrors('pilihan.'.$waka->id);
        }

        $this->assertNull($waka->fresh()->ptk_id);
    }

    public function test_scan_disimpan_di_disk_privat_dan_bisa_dihapus(): void
    {
        Storage::fake(PenandaTangan::DISK_SCAN);
        Storage::fake('public');
        $waka = $this->jabatan('waka-kurikulum');

        $komponen = Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->set('scan.'.$waka->id, UploadedFile::fake()->image('ttd.png', 300, 150))
            ->call('simpanScan', $waka->id)
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Scan tanda tangan Waka Kurikulum disimpan.');

        $jalur = $waka->fresh()->ttd_scan;
        $this->assertStringStartsWith('administrasi/ttd/', $jalur);
        Storage::disk(PenandaTangan::DISK_SCAN)->assertExists($jalur);
        $this->assertEmpty(Storage::disk('public')->allFiles(), 'Scan tanda tangan tidak boleh di disk publik.');

        $komponen->call('hapusScan', $waka->id);
        $this->assertNull($waka->fresh()->ttd_scan);
        Storage::disk(PenandaTangan::DISK_SCAN)->assertMissing($jalur);
    }

    public function test_scan_selain_png_jpg_ditolak(): void
    {
        Storage::fake(PenandaTangan::DISK_SCAN);
        $waka = $this->jabatan('waka-kurikulum');

        Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->set('scan.'.$waka->id, UploadedFile::fake()->create('ttd.svg', 5, 'image/svg+xml'))
            ->call('simpanScan', $waka->id)
            ->assertHasErrors('scan.'.$waka->id);

        $this->assertNull($waka->fresh()->ttd_scan);
    }

    public function test_tambah_dan_hapus_jabatan_tambahan_tetapi_jabatan_bawaan_tidak_bisa_dihapus(): void
    {
        $komponen = Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->set('jabatanBaru', 'Waka Kesiswaan')
            ->call('tambahJabatan')
            ->assertHasNoErrors()
            ->set('jabatanBaru', 'waka kesiswaan')
            ->call('tambahJabatan')
            ->assertHasErrors('jabatanBaru');

        $tambahan = $this->jabatan('waka-kesiswaan');
        $komponen->call('hapusJabatan', $tambahan->id);
        $this->assertModelMissing($tambahan);

        $waka = $this->jabatan('waka-kurikulum');
        $komponen->call('hapusJabatan', $waka->id)->assertDispatched('toast', jenis: 'gagal');
        $this->assertModelExists($waka);
    }

    public function test_tanpa_izin_pengaturan_ditolak(): void
    {
        Role::findOrCreate('hanya-akses', 'web')->givePermissionTo(IzinAdministrasi::AksesAdministrasi->value, IzinAdministrasi::Cetak->value);

        Livewire::actingAs(User::factory()->create()->assignRole('hanya-akses'))
            ->test(self::HALAMAN)
            ->assertForbidden();
    }
}
