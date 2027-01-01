<?php

namespace Tests\Feature\Sarpras;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AksesSarprasTest extends TestCase
{
    use RefreshDatabase;

    public function test_sarpras_bukan_lagi_modul_segera_dan_izinnya_terdaftar(): void
    {
        $this->assertArrayNotHasKey('sarpras', config('sisfo.modul_segera'));
        $this->assertSame(IzinSarpras::class, config('sisfo.izin.Sarpras'));
    }

    public function test_tamu_diarahkan_ke_login_dan_pengguna_tanpa_izin_ditolak(): void
    {
        $this->get(route('sarpras.beranda'))->assertRedirect();

        $guru = User::factory()->create()->assignRole(Peran::Guru->value);
        $barang = Barang::factory()->create();
        foreach ([route('sarpras.beranda'), route('sarpras.barang.detail', $barang), route('sarpras.referensi')] as $url) {
            $this->actingAs($guru)->get($url)->assertForbidden();
        }
    }

    public function test_kepala_sekolah_hanya_bisa_melihat(): void
    {
        $kepsek = User::factory()->create()->assignRole(Peran::KepalaSekolah->value);
        $barang = Barang::factory()->create(['nama_barang' => 'Proyektor Aula']);
        Unit::factory()->for($barang)->create();

        $this->actingAs($kepsek)->get(route('sarpras.beranda'))->assertOk()->assertSee('Proyektor Aula')->assertDontSee(route('sarpras.barang.tambah'), false);
        $this->actingAs($kepsek)->get(route('sarpras.barang.detail', $barang))->assertOk()->assertDontSee('Ubah data pengadaan');
        $this->actingAs($kepsek)->get(route('sarpras.referensi'))->assertOk();

        foreach ([route('sarpras.barang.tambah'), route('sarpras.barang.ubah', $barang), route('sarpras.impor'), route('sarpras.pengaturan')] as $url) {
            $this->actingAs($kepsek)->get($url)->assertForbidden();
        }
    }

    public function test_waka_sarpras_bisa_membuka_semua_halaman(): void
    {
        $waka = User::factory()->create()->assignRole(Peran::WakaSarpras->value);
        $barang = Barang::factory()->create();

        foreach (['sarpras.beranda', 'sarpras.barang.tambah', 'sarpras.impor', 'sarpras.referensi', 'sarpras.pengaturan'] as $rute) {
            $this->actingAs($waka)->get(route($rute))->assertOk()->assertSee('Sarana Prasarana');
        }
        $this->actingAs($waka)->get(route('sarpras.barang.detail', $barang))->assertOk();
        $this->actingAs($waka)->get(route('sarpras.barang.ubah', $barang))->assertOk();
    }

    public function test_tambah_barang_lewat_form_dengan_tanggal_yyyy_mm_dd(): void
    {
        $waka = User::factory()->create()->assignRole(Peran::WakaSarpras->value);
        $kategori = Kategori::query()->where('nama', 'Elektronik')->firstOrFail();

        Livewire::actingAs($waka)->test('sarpras::barang-form')
            ->set('tanggal', '26/02/2026')
            ->set('namaBarang', 'UPS')
            ->set('hargaSatuan', 'Rp 3.500.000')
            ->set('jumlah', '2')
            ->call('simpan')
            ->assertHasErrors(['tanggal' => 'date_format'])
            ->set('tanggal', '2026/02/26')
            ->set('kategoriDipilih', [$kategori->id])
            ->call('simpan')
            ->assertHasNoErrors();

        $barang = Barang::query()->sole();
        $this->assertSame('2026-02-26', $barang->tanggal_perolehan->toDateString());
        $this->assertSame(3500000, $barang->harga_satuan);
        $this->assertSame(['SMK7-2026-0001', 'SMK7-2026-0002'], $barang->unit()->orderBy('id')->pluck('kode_inventaris')->all());
        $this->assertSame([$kategori->id], $barang->kategori->modelKeys());
    }

    public function test_beranda_sekolah_menampilkan_jumlah_unit_kategori_pilihan_saja(): void
    {
        $komputer = Kategori::factory()->create(['nama' => 'Komputer Uji', 'tampil_beranda' => true]);
        $kosong = Kategori::factory()->create(['nama' => 'Kategori Kosong', 'tampil_beranda' => true]);
        $tersembunyi = Kategori::factory()->create(['nama' => 'Mebel Uji', 'tampil_beranda' => false]);

        $laptop = Barang::factory()->create();
        $laptop->kategori()->attach([$komputer->id, $tersembunyi->id]);
        Unit::factory()->for($laptop)->count(3)->create();
        Unit::factory()->for($laptop)->create(['status' => 'dihapuskan']);

        $kursi = Barang::factory()->kolektif()->create();
        $kursi->kategori()->attach($komputer->id);
        Unit::factory()->for($kursi)->create(['jumlah' => 40]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['Sarana', '43', 'Komputer Uji'])
            ->assertDontSee('Kategori Kosong')
            ->assertDontSee('Mebel Uji');
    }
}
