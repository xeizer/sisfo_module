<?php

namespace Tests\Feature\Sarpras;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\StatusUnit;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KelolaUnitTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'sarpras::barang-detail';

    private function petugas(): User
    {
        return User::factory()->create()->assignRole(Peran::WakaSarpras->value);
    }

    public function test_aksi_massal_hanya_mengubah_unit_milik_barang_ini(): void
    {
        $barang = Barang::factory()->create(['jumlah' => 3]);
        $unit = Unit::factory()->for($barang)->count(3)->create();
        $unitLain = Unit::factory()->create();
        $lab = Lokasi::factory()->create(['nama' => 'Lab Uji']);

        Livewire::actingAs($this->petugas())->test(self::HALAMAN, ['barang' => $barang])
            ->set('dipilih', [(string) $unit[0]->id, (string) $unit[1]->id, (string) $unitLain->id])
            ->set('massalLokasi', (string) $lab->id)
            ->set('massalKondisi', 'rusak_ringan')
            ->call('terapkanMassal')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $this->assertSame($lab->id, $unit[0]->fresh()->lokasi_id);
        $this->assertSame(KondisiBarang::RusakRingan, $unit[1]->fresh()->kondisi);
        $this->assertNull($unit[2]->fresh()->lokasi_id);
        $this->assertNull($unitLain->fresh()->lokasi_id, 'Unit barang lain tidak boleh ikut berubah.');
    }

    public function test_aksi_massal_tanpa_pilihan_atau_tanpa_perubahan_ditolak(): void
    {
        $barang = Barang::factory()->create();
        $unit = Unit::factory()->for($barang)->create();

        Livewire::actingAs($this->petugas())->test(self::HALAMAN, ['barang' => $barang])
            ->set('massalStatus', 'dihapuskan')
            ->call('terapkanMassal')
            ->assertHasErrors('dipilih')
            ->set('dipilih', [(string) $unit->id])
            ->set('massalStatus', '')
            ->call('terapkanMassal')
            ->assertHasErrors('massalLokasi');

        $this->assertSame(StatusUnit::Aktif, $unit->fresh()->status);
    }

    public function test_ubah_nomor_seri_unit_dan_hapus_barang_salah_input(): void
    {
        $barang = Barang::factory()->create();
        $unit = Unit::factory()->for($barang)->create();

        $halaman = Livewire::actingAs($this->petugas())->test(self::HALAMAN, ['barang' => $barang])
            ->call('bukaUbahUnit', $unit->id)
            ->set('nomorSeri', ' SN-123 ')
            ->call('simpanUnit')
            ->assertHasNoErrors();
        $this->assertSame('SN-123', $unit->fresh()->nomor_seri);

        $halaman->call('hapusBarang')->assertHasErrors('barang');
        $this->assertNotNull($barang->fresh(), 'Unit bernomor seri membuat barang tidak bisa dihapus.');

        $unit->update(['nomor_seri' => null]);
        Livewire::actingAs($this->petugas())->test(self::HALAMAN, ['barang' => $barang])
            ->call('hapusBarang')
            ->assertRedirect(route('sarpras.beranda'));
        $this->assertNull($barang->fresh());
    }

    public function test_pemilik_akses_saja_tidak_bisa_mengubah_unit(): void
    {
        $barang = Barang::factory()->create();
        $unit = Unit::factory()->for($barang)->create();
        $kepsek = User::factory()->create()->assignRole(Peran::KepalaSekolah->value);

        Livewire::actingAs($kepsek)->test(self::HALAMAN, ['barang' => $barang])
            ->set('dipilih', [(string) $unit->id])
            ->set('massalStatus', 'dihapuskan')
            ->call('terapkanMassal')
            ->assertForbidden();

        $this->assertSame(StatusUnit::Aktif, $unit->fresh()->status);
    }
}
