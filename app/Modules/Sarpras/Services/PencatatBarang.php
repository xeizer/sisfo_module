<?php

namespace App\Modules\Sarpras\Services;

use App\Models\User;
use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\StatusUnit;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan barang beserta unitnya. Per unit: satu unit per jumlah, masing-masing dengan kode inventaris.
 * Kolektif (dan semua barang habis pakai): satu unit berisi seluruh jumlah.
 */
class PencatatBarang
{
    public function __construct(private PembuatKodeInventaris $pembuatKode) {}

    /**
     * Simpan barang baru dan buat unitnya.
     *
     * @param  array<string, mixed>  $data  kolom sarpras_barang yang sudah divalidasi
     * @param  list<int>  $idKategori
     */
    public function simpanBaru(array $data, array $idKategori, ?int $idLokasi, KondisiBarang $kondisi, ?User $pembuat): Barang
    {
        return DB::transaction(function () use ($data, $idKategori, $idLokasi, $kondisi, $pembuat): Barang {
            $data = $this->rapikan($data);
            $barang = Barang::query()->create([...$data, 'dibuat_oleh' => $pembuat?->id]);
            $barang->kategori()->sync($idKategori);
            $this->buatUnit($barang, $barang->jumlah, $idLokasi, $kondisi);

            return $barang;
        });
    }

    /**
     * Perbarui data pengadaan. Jenis dan cara pencatatan tidak bisa diubah setelah disimpan. Menambah jumlah membuat unit baru (belum ditempatkan);
     * mengurangi jumlah hanya membuang unit "bersih" terbaru.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $idKategori
     */
    public function perbarui(Barang $barang, array $data, array $idKategori): Barang
    {
        return DB::transaction(function () use ($barang, $data, $idKategori): Barang {
            $barang = Barang::query()->lockForUpdate()->findOrFail($barang->id);
            $data = $this->rapikan([...$data, 'jenis' => $barang->jenis->value, 'pencatatan' => $barang->pencatatan->value]);

            $jumlahLama = $barang->jumlah;
            $jumlahBaru = (int) $data['jumlah'];

            if ($barang->pencatatan === CaraPencatatan::Kolektif) {
                $barang->unit()->update(['jumlah' => $jumlahBaru]);
            } elseif ($jumlahBaru > $jumlahLama) {
                $barang->update($data);
                $this->buatUnit($barang, $jumlahBaru - $jumlahLama, null, KondisiBarang::Baik);
            } elseif ($jumlahBaru < $jumlahLama) {
                $this->buangUnitBersih($barang, $jumlahLama - $jumlahBaru);
            }

            $barang->update($data);
            $barang->kategori()->sync($idKategori);

            return $barang->refresh();
        });
    }

    /**
     * Hapus barang salah input. Hanya boleh bila semua unitnya masih bersih; nomor kodenya tidak dipakai ulang.
     */
    public function hapus(Barang $barang): void
    {
        DB::transaction(function () use ($barang): void {
            $barang = Barang::query()->lockForUpdate()->findOrFail($barang->id);

            if ($barang->unit()->get()->contains(fn (Unit $unit): bool => ! $unit->bersih())) {
                throw ValidationException::withMessages(['barang' => 'Barang tidak bisa dihapus karena sebagian unit sudah ditempatkan, diberi nomor seri, berubah kondisi, atau dihapuskan. Tandai unitnya "Dihapuskan" bila barang sudah tidak dipakai.']);
            }

            $barang->delete();
        });
    }

    /**
     * Buat $banyak unit untuk barang (per unit), atau satu unit kolektif berisi seluruh jumlah.
     */
    public function buatUnit(Barang $barang, int $banyak, ?int $idLokasi, KondisiBarang $kondisi): void
    {
        $kolektif = $barang->pencatatan === CaraPencatatan::Kolektif;
        $jumlahKode = $kolektif ? 1 : $banyak;
        $tahun = (int) $barang->tanggal_perolehan->format('Y');

        $kode = $this->pembuatKode->kodeInventaris($tahun, $jumlahKode);
        $register = filled($barang->kode_barang) ? $this->pembuatKode->nomorRegister($barang->kode_barang, $jumlahKode) : array_fill(0, $jumlahKode, null);

        $sekarang = now();
        $baris = [];
        foreach ($kode as $i => $kodeInventaris) {
            $baris[] = [
                'barang_id' => $barang->id,
                'kode_inventaris' => $kodeInventaris,
                'nomor_register' => $register[$i],
                'jumlah' => $kolektif ? $banyak : 1,
                'lokasi_id' => $idLokasi,
                'kondisi' => $kondisi->value,
                'status' => StatusUnit::Aktif->value,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];
        }

        foreach (array_chunk($baris, 200) as $potong) {
            Unit::query()->insert($potong);
        }
    }

    /**
     * Barang habis pakai selalu kolektif; harga/jumlah jadi bilangan bulat; teks kosong jadi null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function rapikan(array $data): array
    {
        if (($data['jenis'] ?? null) === JenisBarang::HabisPakai->value) {
            $data['pencatatan'] = CaraPencatatan::Kolektif->value;
        }

        foreach ($data as $kolom => $nilai) {
            if (is_string($nilai)) {
                $nilai = trim($nilai);
                $data[$kolom] = $nilai === '' ? null : $nilai;
            }
        }

        $data['harga_satuan'] = (int) $data['harga_satuan'];
        $data['jumlah'] = (int) $data['jumlah'];

        return $data;
    }

    private function buangUnitBersih(Barang $barang, int $banyak): void
    {
        $bersih = $barang->unit()->orderByDesc('id')->get()->filter(fn (Unit $unit): bool => $unit->bersih())->take($banyak);

        if ($bersih->count() < $banyak) {
            throw ValidationException::withMessages(['jumlah' => "Jumlah hanya bisa dikurangi {$bersih->count()} lagi: unit lain sudah ditempatkan, diberi nomor seri, berubah kondisi, atau dihapuskan."]);
        }

        Unit::query()->whereKey($bersih->modelKeys())->delete();
    }
}
