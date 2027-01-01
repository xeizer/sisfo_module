<?php

namespace Tests\Feature\Sarpras;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
use App\Modules\Sarpras\Services\PembuatKodeInventaris;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReferensiSarprasTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'sarpras::referensi';

    private function petugas(): User
    {
        return User::factory()->create()->assignRole(Peran::WakaSarpras->value);
    }

    public function test_migration_mengisi_kategori_dan_lokasi_awal(): void
    {
        foreach (['Elektronik', 'ATK', 'Perpustakaan'] as $nama) {
            $this->assertTrue(Kategori::query()->where('nama', $nama)->exists(), "Kategori {$nama} belum diisi.");
        }
        foreach (['Ruang TU', 'Ruang Instruktur', 'Gudang'] as $nama) {
            $this->assertTrue(Lokasi::query()->where('nama', $nama)->exists(), "Lokasi {$nama} belum diisi.");
        }
    }

    public function test_tambah_dan_ubah_kategori_serta_nama_kembar_ditolak(): void
    {
        $halaman = Livewire::actingAs($this->petugas())->test(self::HALAMAN)
            ->call('bukaForm', 'kategori')
            ->set('nama', '  Alat   Musik ')
            ->set('tampilBeranda', true)
            ->call('simpan')
            ->assertHasNoErrors();

        $kategori = Kategori::query()->where('nama', 'Alat Musik')->sole();
        $this->assertTrue($kategori->tampil_beranda);

        $halaman->call('bukaForm', 'kategori')->set('nama', 'elektronik')->call('simpan')->assertHasErrors('nama');

        $halaman->call('bukaForm', 'kategori', $kategori->id)->set('aktif', false)->call('simpan')->assertHasNoErrors();
        $this->assertFalse($kategori->fresh()->aktif);
    }

    public function test_tambah_lokasi_dan_yang_masih_dipakai_tidak_bisa_dihapus(): void
    {
        $halaman = Livewire::actingAs($this->petugas())->test(self::HALAMAN)
            ->call('bukaForm', 'lokasi')
            ->set('nama', 'Ruang OSIS')
            ->set('jenisLokasi', 'kantor')
            ->call('simpan')
            ->assertHasNoErrors();
        $osis = Lokasi::query()->where('nama', 'Ruang OSIS')->sole();

        Unit::factory()->create(['lokasi_id' => $osis->id]);
        $halaman->call('hapus', 'lokasi', $osis->id)->assertDispatched('toast', jenis: 'peringatan');
        $this->assertNotNull($osis->fresh());

        $kosong = Lokasi::factory()->create();
        $halaman->call('hapus', 'lokasi', $kosong->id);
        $this->assertNull($kosong->fresh());

        $kategori = Kategori::factory()->create();
        Barang::factory()->create()->kategori()->attach($kategori->id);
        $halaman->call('hapus', 'kategori', $kategori->id);
        $this->assertNotNull($kategori->fresh(), 'Kategori yang dipakai barang tidak boleh dihapus.');
    }

    public function test_pemilik_akses_saja_tidak_bisa_mengubah_referensi(): void
    {
        $kepsek = User::factory()->create()->assignRole(Peran::KepalaSekolah->value);
        $kategori = Kategori::query()->where('nama', 'ATK')->sole();

        Livewire::actingAs($kepsek)->test(self::HALAMAN)
            ->assertSee('ATK')
            ->assertDontSee('+ Kategori')
            ->call('alihkanBeranda', $kategori->id)
            ->assertForbidden();

        $this->assertFalse($kategori->fresh()->tampil_beranda);
    }

    public function test_pengaturan_prefiks_dipakai_untuk_kode_baru(): void
    {
        Livewire::actingAs($this->petugas())->test('sarpras::pengaturan')
            ->set('prefiks', 'smk 7')
            ->call('simpan')
            ->assertHasErrors('prefiks')
            ->set('prefiks', 'skansa')
            ->set('kodeLokasi', '11.01.61.00.110101.00023')
            ->call('simpan')
            ->assertHasNoErrors();

        $this->assertSame('SKANSA', Pengaturan::ambil(PembuatKodeInventaris::KUNCI_PREFIKS));
        $this->assertSame('11.01.61.00.110101.00023', Pengaturan::ambil(PembuatKodeInventaris::KUNCI_KODE_LOKASI));
        $this->assertSame('SKANSA', app(PembuatKodeInventaris::class)->prefiks());
    }
}
