<?php

namespace Tests\Feature\Sarpras;

use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
use App\Modules\Sarpras\Services\PencatatBarang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PencatatBarangTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    private function dataBarang(array $ubah = []): array
    {
        return [
            'nomor_bast' => 'BAST/01/2026', 'tanggal_perolehan' => '2026-02-26', 'penyedia' => 'CV Uji', 'sumber_dana' => 'bos_reguler',
            'kode_barang' => null, 'nama_barang' => 'UPS', 'nama_spesifik' => null, 'harga_satuan' => 3500000, 'jumlah' => 3,
            'satuan' => 'Unit', 'jenis' => 'modal', 'pencatatan' => 'per_unit', ...$ubah,
        ];
    }

    private function simpan(array $ubah = [], ?int $idLokasi = null): Barang
    {
        return app(PencatatBarang::class)->simpanBaru($this->dataBarang($ubah), [], $idLokasi, KondisiBarang::Baik, null);
    }

    public function test_per_unit_membuat_kode_berurutan_per_tahun_yang_tidak_dipakai_ulang(): void
    {
        $pertama = $this->simpan();
        $this->assertSame(['SMK7-2026-0001', 'SMK7-2026-0002', 'SMK7-2026-0003'], $pertama->unit()->orderBy('id')->pluck('kode_inventaris')->all());
        $this->assertSame([1, 1, 1], $pertama->unit()->pluck('jumlah')->all());

        app(PencatatBarang::class)->hapus($pertama);
        $kedua = $this->simpan(['jumlah' => 1]);
        $tahunLain = $this->simpan(['jumlah' => 1, 'tanggal_perolehan' => '2025-07-01']);

        $this->assertSame('SMK7-2026-0004', $kedua->unit()->value('kode_inventaris'), 'Nomor barang yang dihapus tidak boleh dipakai ulang.');
        $this->assertSame('SMK7-2025-0001', $tahunLain->unit()->value('kode_inventaris'));
    }

    public function test_kolektif_dan_habis_pakai_membuat_satu_unit_berisi_seluruh_jumlah(): void
    {
        $kolektif = $this->simpan(['pencatatan' => 'kolektif', 'jumlah' => 40, 'nama_barang' => 'Kursi']);
        $habisPakai = $this->simpan(['jenis' => 'habis_pakai', 'pencatatan' => 'per_unit', 'jumlah' => 10, 'nama_barang' => 'Kertas']);

        $this->assertSame([40], $kolektif->unit()->pluck('jumlah')->all());
        $this->assertSame(CaraPencatatan::Kolektif, $habisPakai->pencatatan, 'Barang habis pakai selalu kolektif.');
        $this->assertSame([10], $habisPakai->unit()->pluck('jumlah')->all());
    }

    public function test_nomor_register_berurutan_per_kode_barang(): void
    {
        $this->simpan(['kode_barang' => '1.3.2.10.02', 'jumlah' => 2]);
        $kedua = $this->simpan(['kode_barang' => '1.3.2.10.02', 'jumlah' => 2, 'nomor_bast' => 'BAST/02/2026']);

        $this->assertSame([3, 4], $kedua->unit()->orderBy('id')->pluck('nomor_register')->all());
    }

    public function test_ubah_jumlah_menambah_unit_baru_dan_hanya_membuang_unit_bersih(): void
    {
        $barang = $this->simpan();
        $pencatat = app(PencatatBarang::class);

        $barang = $pencatat->perbarui($barang, $this->dataBarang(['jumlah' => 5]), []);
        $this->assertSame(5, $barang->unit()->count());

        $lokasi = Lokasi::factory()->create();
        $barang->unit()->orderBy('id')->limit(4)->get()->each(fn (Unit $unit) => $unit->update(['lokasi_id' => $lokasi->id]));

        $barang = $pencatat->perbarui($barang, $this->dataBarang(['jumlah' => 4]), []);
        $this->assertSame(4, $barang->unit()->count());
        $this->assertSame(0, $barang->unit()->whereNull('lokasi_id')->count(), 'Yang dibuang harus unit yang belum ditempatkan.');

        try {
            $pencatat->perbarui($barang, $this->dataBarang(['jumlah' => 2]), []);
            $this->fail('Mengurangi unit yang sudah ditempatkan seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jumlah', $e->errors());
        }
        $this->assertSame(4, $barang->fresh()->jumlah);
        $this->assertSame(4, $barang->unit()->count());
    }

    public function test_barang_dengan_unit_yang_sudah_dipakai_tidak_bisa_dihapus(): void
    {
        $barang = $this->simpan([], Lokasi::factory()->create()->id);

        $this->expectException(ValidationException::class);
        try {
            app(PencatatBarang::class)->hapus($barang);
        } finally {
            $this->assertNotNull($barang->fresh());
        }
    }
}
