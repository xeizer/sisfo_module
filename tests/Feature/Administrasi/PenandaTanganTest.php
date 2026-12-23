<?php

namespace Tests\Feature\Administrasi;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\GolonganJabatan;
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

    public function test_migration_menyediakan_jabatan_bawaan_dengan_golongan(): void
    {
        $this->assertSame(
            [
                'kepala-sekolah' => 'kepala-sekolah',
                'waka-kurikulum' => 'waka',
                'waka-kesiswaan' => 'waka',
                'waka-humas' => 'waka',
                'waka-sarpras' => 'waka',
                'koordinator-piket' => 'lainnya',
            ],
            PenandaTangan::query()->orderBy('urutan')->get()->mapWithKeys(fn (PenandaTangan $p): array => [$p->kode => $p->golongan->value])->all(),
        );
    }

    public function test_golongan_jabatan_tambahan_bisa_diubah_tetapi_jabatan_tetap_tidak(): void
    {
        $tambahan = PenandaTangan::factory()->create(['kode' => 'kajur-tjkt', 'jabatan' => 'Kajur TJKT']);
        $waka = $this->jabatan('waka-kurikulum');

        Livewire::actingAs($this->pengelola())
            ->test(self::HALAMAN)
            ->set('golongan.'.$tambahan->id, GolonganJabatan::Kajur->value)
            ->call('simpanGolongan', $tambahan->id)
            ->assertDispatched('toast', pesan: 'Golongan Kajur TJKT disimpan.')
            ->set('golongan.'.$waka->id, GolonganJabatan::Lainnya->value)
            ->call('simpanGolongan', $waka->id)
            ->assertSet('golongan.'.$waka->id, GolonganJabatan::Waka->value);

        $this->assertSame(GolonganJabatan::Kajur, $tambahan->fresh()->golongan);
        $this->assertSame(GolonganJabatan::Waka, $waka->fresh()->golongan);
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
            ->set('jabatanBaru', 'Kajur TJKT')
            ->set('golonganBaru', GolonganJabatan::Kajur->value)
            ->call('tambahJabatan')
            ->assertHasNoErrors()
            ->set('jabatanBaru', 'kajur tjkt')
            ->call('tambahJabatan')
            ->assertHasErrors('jabatanBaru');

        $tambahan = $this->jabatan('kajur-tjkt');
        $this->assertSame(GolonganJabatan::Kajur, $tambahan->golongan);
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
