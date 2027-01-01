<?php

namespace Tests\Feature\Sarpras;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
use App\Modules\Sarpras\Services\PembacaRekapBos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Shared\Date as TanggalExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImporBarangTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'sarpras::impor';

    /**
     * Rekap tiruan berformat BOS: judul di baris 3, data mulai baris 4, lalu baris total dan tanda tangan.
     */
    private function buatRekap(): string
    {
        $buku = new Spreadsheet;
        $lembar = $buku->getActiveSheet();
        $lembar->setCellValue('A1', 'REKAP BELANJA MODAL');
        $lembar->fromArray(['No', 'Nomor BAST', 'Tanggal BAST', 'Nama Penyedia', 'Sumber', 'Kode Barang', 'Nama Barang', 'Nama Spesifik', 'Merk', 'Harga Satuan', 'Jumlah', 'Satuan', 'Total Harga', 'Lokasi', 'Kategori', 'Jenis'], null, 'A3');
        $lembar->fromArray([1, 'BAST/UJI/1', '2026/02/26', 'CV Uji', 'BOS', '1.3.2.10.02', 'UPS', 'UPS 1200VA', 'Merk A', 3500000, 3, 'unit', 10500000, 'Lab Uji', 'Elektronik', 'sembarang'], null, 'A4');
        $lembar->fromArray([2, 'BAST/UJI/2', null, 'CV Uji', 'BOS', '1.3.2.05.01', 'Kipas Angin', null, null, 'Rp 1.000.000', 2, 'Unit', null, null, null], null, 'A5');
        $lembar->setCellValue('C5', TanggalExcel::PHPToExcel(new \DateTimeImmutable('2026-11-03')));
        $lembar->fromArray([3, 'BAST/LAMA', '26/02/2026', 'CV Uji', 'BOS', '1.3.2.10.02', 'Printer', 'Printer Lama', null, 2000000, 1, 'Unit', 2000000, null, null], null, 'A6');
        $lembar->fromArray([4, 'BAST/UJI/3', 'bukan tanggal', 'CV Uji', 'BOS', null, 'Meja', null, null, 500000, 1, 'Unit', 500000, null, null], null, 'A7');
        $lembar->fromArray([5, 'BAST/UJI/4', '2026/03/01', 'CV Uji', 'BOS', null, 'Kertas HVS', 'Kertas A4', null, 50000, 20, 'Rim', 1000000, null, 'ATK', 'Habis Pakai'], null, 'A8');
        $lembar->setCellValue('J9', 'TOTAL');
        $lembar->setCellValue('M9', '=SUM(M4:M8)');
        $lembar->setCellValue('B10', 'Kepala Sekolah');

        $jalur = tempnam(sys_get_temp_dir(), 'rekap').'.xlsx';
        (new Xlsx($buku))->save($jalur);

        return $jalur;
    }

    private function siapkanReferensi(): void
    {
        Lokasi::factory()->create(['nama' => 'Lab Uji']);
        $this->assertTrue(Kategori::query()->where('nama', 'Elektronik')->exists(), 'Kategori Elektronik diisi awal oleh migration.');
        Barang::factory()->create(['nomor_bast' => 'BAST/LAMA', 'kode_barang' => '1.3.2.10.02', 'nama_spesifik' => 'Printer Lama']);
    }

    public function test_pembaca_mengenali_tanggal_ambigu_dobel_galat_dan_melewati_baris_total(): void
    {
        $this->siapkanReferensi();

        $baris = collect(app(PembacaRekapBos::class)->baca($this->buatRekap()))->keyBy('baris');

        $this->assertSame([4, 5, 6, 7, 8], $baris->keys()->all(), 'Baris total dan tanda tangan harus dilewati.');

        $this->assertSame('2026-02-26', $baris[4]['tanggal']);
        $this->assertSame('Unit', $baris[4]['data']['satuan']);
        $this->assertSame('bos_reguler', $baris[4]['data']['sumber_dana']);
        $this->assertNotNull($baris[4]['lokasi_id']);
        $this->assertCount(1, $baris[4]['kategori_id']);

        $this->assertNull($baris[5]['tanggal']);
        $this->assertSame(['asli' => '2026-11-03', 'tukar' => '2026-03-11'], $baris[5]['pilihanTanggal']);
        $this->assertSame(1000000, $baris[5]['data']['harga_satuan']);

        $this->assertTrue($baris[6]['dobel'], 'BAST + kode + nama spesifik yang sudah ada harus ditandai dobel.');
        $this->assertSame('2026-02-26', $baris[6]['tanggal'], 'Teks DD/MM/YYYY lama tetap terbaca.');

        $this->assertNotEmpty($baris[7]['galat']);

        $this->assertNull($baris[4]['jenis']);
        $this->assertStringContainsString('sembarang', implode(' ', $baris[4]['peringatan']), 'Jenis yang tidak dikenal harus diberi peringatan.');
        $this->assertSame('habis_pakai', $baris[8]['jenis']);
    }

    public function test_impor_lewat_halaman_setelah_memilih_tanggal_ambigu(): void
    {
        $this->siapkanReferensi();
        $petugas = User::factory()->create()->assignRole(Peran::WakaSarpras->value);
        $berkas = UploadedFile::fake()->createWithContent('rekap.xlsx', file_get_contents($this->buatRekap()));

        $halaman = Livewire::actingAs($petugas)->test(self::HALAMAN)
            ->set('berkas', $berkas)
            ->assertHasNoErrors()
            ->assertSet('berkas', null)
            ->assertSee('sudah dibaca')
            ->assertSee('UPS 1200VA')
            ->assertSee('2026/03/11')
            ->call('impor')
            ->assertHasErrors('pilihanTanggal');

        $this->assertSame(1, Barang::query()->count(), 'Belum boleh ada yang diimpor sebelum tanggal ambigu dipilih.');

        $halaman->call('pilihSemuaTanggal', 'tukar')
            ->call('impor')
            ->assertHasNoErrors()
            ->assertRedirect(route('sarpras.beranda'));

        $ups = Barang::query()->where('nama_spesifik', 'UPS 1200VA')->firstOrFail();
        $this->assertSame(3, $ups->unit()->whereNotNull('lokasi_id')->count());
        $this->assertSame(['Elektronik'], $ups->kategori->pluck('nama')->all());
        $this->assertSame($petugas->id, $ups->dibuat_oleh);

        $kipas = Barang::query()->where('nama_barang', 'Kipas Angin')->firstOrFail();
        $this->assertSame('2026-03-11', $kipas->tanggal_perolehan->toDateString());

        $this->assertSame(JenisBarang::Modal, $ups->jenis, 'Jenis tidak dikenal memakai jenis bawaan.');

        $kertas = Barang::query()->where('nama_barang', 'Kertas HVS')->firstOrFail();
        $this->assertSame(JenisBarang::HabisPakai, $kertas->jenis);
        $this->assertSame(CaraPencatatan::Kolektif, $kertas->pencatatan);
        $this->assertSame([20], $kertas->unit()->pluck('jumlah')->all());

        $this->assertSame(4, Barang::query()->count(), 'Baris dobel dan baris galat tidak diimpor.');
        $this->assertSame(5, (int) Unit::query()->whereHas('barang', fn ($q) => $q->whereIn('nomor_bast', ['BAST/UJI/1', 'BAST/UJI/2']))->sum('jumlah'));
    }

    public function test_berkas_bukan_xlsx_ditolak(): void
    {
        $petugas = User::factory()->create()->assignRole(Peran::WakaSarpras->value);

        Livewire::actingAs($petugas)->test(self::HALAMAN)
            ->set('berkas', UploadedFile::fake()->create('rekap.csv', 10, 'text/csv'))
            ->assertHasErrors('berkas')
            ->assertSet('tokenPratinjau', null);
    }

    public function test_templat_impor_bisa_diunduh(): void
    {
        $petugas = User::factory()->create()->assignRole(Peran::WakaSarpras->value);

        Livewire::actingAs($petugas)->test(self::HALAMAN)
            ->call('unduhTemplat')
            ->assertFileDownloaded('templat-impor-sarpras.xlsx');
    }

    public function test_tanpa_izin_impor_ditolak(): void
    {
        $kepsek = User::factory()->create()->assignRole(Peran::KepalaSekolah->value);

        $this->actingAs($kepsek)->get(route('sarpras.impor'))->assertForbidden();
    }
}
