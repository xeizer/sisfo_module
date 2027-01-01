<?php

namespace App\Modules\Sarpras\Services;

use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\SumberDana;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Lokasi;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Excel as JenisBerkas;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as TanggalExcel;
use RuntimeException;
use Throwable;

/**
 * Membaca berkas Excel berformat Rekap Belanja Modal (BOS) menjadi baris pratinjau impor.
 * Baris judul kolom dicari otomatis (boleh tidak di baris 1); baris tanpa Nama Barang (total, tanda tangan) dilewati.
 * Tanggal Excel asli yang hari dan bulannya sama-sama ≤ 12 ditandai ambigu, karena sering tertukar (mis. tampil
 * 11/3/2026 padahal tersimpan 3 November 2026); petugas memilih tafsirannya di pratinjau.
 */
class PembacaRekapBos
{
    public const int BATAS_BARIS = 1000;

    /** Judul kolom (dinormalkan: huruf kecil tanpa spasi/tanda baca) => kunci internal. */
    private const array JUDUL = [
        'nomorbast' => 'nomor_bast', 'nobast' => 'nomor_bast',
        'tanggalbast' => 'tanggal', 'tglbast' => 'tanggal', 'tanggalperolehan' => 'tanggal',
        'namapenyedia' => 'penyedia', 'penyedia' => 'penyedia',
        'sumber' => 'sumber_dana', 'sumberdana' => 'sumber_dana',
        'kodebarang' => 'kode_barang',
        'namabarang' => 'nama_barang',
        'namaspesifik' => 'nama_spesifik',
        'spesifikasi' => 'spesifikasi',
        'merk' => 'merk', 'merek' => 'merk',
        'warna' => 'warna',
        'bahan' => 'bahan',
        'hargasatuan' => 'harga_satuan',
        'jumlah' => 'jumlah',
        'satuan' => 'satuan',
        'totalharga' => 'total_harga',
        'keterangan' => 'keterangan',
        'lokasi' => 'lokasi', 'lokasipenyimpanan' => 'lokasi',
        'kategori' => 'kategori',
        'pencatatan' => 'pencatatan',
        'jenis' => 'jenis', 'jenisbarang' => 'jenis',
    ];

    /** Panjang maksimal kolom teks (sama dengan migration). */
    private const array PANJANG = [
        'nomor_bast' => 100, 'penyedia' => 150, 'kode_barang' => 40, 'nama_barang' => 200, 'nama_spesifik' => 200,
        'spesifikasi' => 2000, 'merk' => 100, 'warna' => 50, 'bahan' => 50, 'satuan' => 30, 'keterangan' => 300,
    ];

    /**
     * @return list<array{baris: int, data: array<string, mixed>, tanggal: ?string, pilihanTanggal: ?array{asli: string, tukar: string}, lokasi_id: ?int, lokasi: ?string, kategori_id: list<int>, pencatatan: ?string, jenis: ?string, galat: list<string>, peringatan: list<string>, dobel: bool}>
     *
     * @throws RuntimeException bila berkas tidak terbaca atau tidak memuat judul kolom rekap
     */
    public function baca(string|UploadedFile $berkas): array
    {
        try {
            $lembar = Excel::toArray(new class implements ToArray
            {
                /**
                 * @param  array<array-key, mixed>  $array
                 */
                public function array(array $array): void {}
            }, $berkas, null, JenisBerkas::XLSX);
        } catch (Throwable $e) {
            report($e);

            throw new RuntimeException('Berkas tidak bisa dibaca. Pastikan berkas Excel .xlsx yang valid.');
        }

        foreach ($lembar as $baris) {
            $judul = $this->cariBarisJudul($baris);
            if ($judul !== null) {
                return $this->bacaBaris($baris, $judul[0], $judul[1]);
            }
        }

        throw new RuntimeException('Judul kolom rekap tidak ditemukan. Minimal harus ada kolom "Nama Barang", "Tanggal BAST", "Harga Satuan", dan "Jumlah".');
    }

    /**
     * @param  list<array<int, mixed>>  $baris
     * @return array{0: int, 1: array<string, int>}|null indeks baris judul dan peta kunci => indeks kolom
     */
    private function cariBarisJudul(array $baris): ?array
    {
        foreach (array_slice($baris, 0, 30, true) as $indeks => $sel) {
            $peta = [];
            foreach ($sel as $kolom => $isi) {
                $kunci = self::JUDUL[$this->normalkan($isi)] ?? null;
                if ($kunci !== null && ! isset($peta[$kunci])) {
                    $peta[$kunci] = $kolom;
                }
            }

            if (isset($peta['nama_barang'], $peta['tanggal'], $peta['harga_satuan'], $peta['jumlah'])) {
                return [$indeks, $peta];
            }
        }

        return null;
    }

    /**
     * @param  list<array<int, mixed>>  $semua
     * @param  array<string, int>  $peta
     * @return list<array<string, mixed>>
     */
    private function bacaBaris(array $semua, int $indeksJudul, array $peta): array
    {
        $lokasi = Lokasi::query()->where('aktif', true)->pluck('id', 'nama')->mapWithKeys(fn (int $id, string $nama): array => [mb_strtolower($nama) => $id])->all();
        $kategori = Kategori::query()->where('aktif', true)->pluck('id', 'nama')->mapWithKeys(fn (int $id, string $nama): array => [mb_strtolower($nama) => $id])->all();

        $hasil = [];
        $kunciDiBerkas = [];

        foreach (array_slice($semua, $indeksJudul + 1, null, true) as $indeks => $sel) {
            $ambil = fn (string $kunci): mixed => isset($peta[$kunci]) ? ($sel[$peta[$kunci]] ?? null) : null;
            $teks = fn (string $kunci): ?string => $this->teks($ambil($kunci));

            if ($teks('nama_barang') === null) {
                continue;
            }

            if (count($hasil) >= self::BATAS_BARIS) {
                throw new RuntimeException('Berkas berisi lebih dari '.self::BATAS_BARIS.' barang. Pecah menjadi beberapa berkas.');
            }

            $galat = [];
            $peringatan = [];

            $data = [];
            foreach (['nomor_bast', 'penyedia', 'kode_barang', 'nama_barang', 'nama_spesifik', 'spesifikasi', 'merk', 'warna', 'bahan', 'satuan', 'keterangan'] as $kunci) {
                $nilai = $teks($kunci);
                if ($nilai !== null && mb_strlen($nilai) > self::PANJANG[$kunci]) {
                    $galat[] = "Isian {$this->label($kunci)} lebih dari ".self::PANJANG[$kunci].' karakter.';
                }
                $data[$kunci] = $nilai;
            }
            $data['satuan'] ??= 'Unit';
            $data['satuan'] = mb_convert_case($data['satuan'], MB_CASE_TITLE);

            if ($data['kode_barang'] !== null && preg_match('/^[0-9.]+$/', $data['kode_barang']) !== 1) {
                $peringatan[] = 'Kode barang tidak berformat angka dan titik.';
            }

            $sumber = SumberDana::dariTeks($teks('sumber_dana'));
            if ($sumber === null) {
                $sumber = SumberDana::Lainnya;
                $peringatan[] = 'Sumber dana "'.($teks('sumber_dana') ?? '(kosong)').'" tidak dikenal, dicatat sebagai Lainnya.';
            }
            $data['sumber_dana'] = $sumber->value;

            $harga = $this->angka($ambil('harga_satuan'));
            if ($harga === null || $harga < 0) {
                $galat[] = 'Harga satuan tidak valid.';
            }
            $data['harga_satuan'] = $harga ?? 0;

            $jumlah = $this->angka($ambil('jumlah'));
            if ($jumlah === null || $jumlah < 1 || $jumlah > 10000) {
                $galat[] = 'Jumlah harus bilangan bulat 1–10.000.';
            }
            $data['jumlah'] = $jumlah ?? 0;

            $total = $this->angka($ambil('total_harga'));
            if ($total !== null && $harga !== null && $jumlah !== null && $total !== $harga * $jumlah) {
                $peringatan[] = 'Total Harga di Excel ('.number_format($total, 0, ',', '.').') berbeda dengan harga × jumlah; sistem memakai harga × jumlah.';
            }

            [$tanggal, $pilihanTanggal, $galatTanggal] = $this->tanggal($ambil('tanggal'));
            if ($galatTanggal !== null) {
                $galat[] = $galatTanggal;
            }

            $idLokasi = null;
            $namaLokasi = $teks('lokasi');
            if ($namaLokasi !== null) {
                $idLokasi = $lokasi[mb_strtolower($namaLokasi)] ?? null;
                if ($idLokasi === null) {
                    $peringatan[] = "Lokasi \"{$namaLokasi}\" tidak ada, unit dibiarkan belum ditempatkan.";
                }
            }

            $idKategori = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $teks('kategori')))) as $namaKategori) {
                $id = $kategori[mb_strtolower($namaKategori)] ?? null;
                if ($id === null) {
                    $peringatan[] = "Kategori \"{$namaKategori}\" tidak ada, diabaikan.";
                } else {
                    $idKategori[] = $id;
                }
            }

            $teksJenis = $teks('jenis');
            $jenis = match ($this->normalkan($teksJenis)) {
                'modal', 'barangmodal' => JenisBarang::Modal->value,
                'habispakai', 'baranghabispakai', 'bhp' => JenisBarang::HabisPakai->value,
                default => null,
            };
            if ($teksJenis !== null && $jenis === null) {
                $peringatan[] = "Jenis \"{$teksJenis}\" tidak dikenal, dipakai jenis bawaan.";
            }

            $pencatatan = match ($this->normalkan($ambil('pencatatan'))) {
                'perunit', 'satuan' => CaraPencatatan::PerUnit->value,
                'kolektif' => CaraPencatatan::Kolektif->value,
                default => null,
            };

            $kunciDobel = $this->kunciDobel($data['nomor_bast'], $data['kode_barang'], $data['nama_spesifik']);
            $dobel = $kunciDobel !== null && isset($kunciDiBerkas[$kunciDobel]);
            if ($kunciDobel !== null) {
                $kunciDiBerkas[$kunciDobel] = true;
            }

            $hasil[] = [
                'baris' => $indeks + 1,
                'data' => $data,
                'tanggal' => $tanggal,
                'pilihanTanggal' => $pilihanTanggal,
                'lokasi_id' => $idLokasi,
                'lokasi' => $namaLokasi,
                'kategori_id' => array_values(array_unique($idKategori)),
                'pencatatan' => $pencatatan,
                'jenis' => $jenis,
                'galat' => $galat,
                'peringatan' => $peringatan,
                'dobel' => $dobel,
            ];
        }

        return $this->tandaiSudahAda($hasil);
    }

    /**
     * Tandai baris yang sudah pernah diimpor (Nomor BAST + Kode Barang + Nama Spesifik sama).
     *
     * @param  list<array<string, mixed>>  $hasil
     * @return list<array<string, mixed>>
     */
    public function tandaiSudahAda(array $hasil): array
    {
        $bast = array_values(array_filter(array_unique(array_map(fn (array $baris): ?string => $baris['data']['nomor_bast'], $hasil))));
        $sudahAda = [];

        foreach (array_chunk($bast, 500) as $potong) {
            Barang::query()->whereIn('nomor_bast', $potong)->get(['nomor_bast', 'kode_barang', 'nama_spesifik'])
                ->each(function (Barang $barang) use (&$sudahAda): void {
                    $sudahAda[$this->kunciDobel($barang->nomor_bast, $barang->kode_barang, $barang->nama_spesifik)] = true;
                });
        }

        foreach ($hasil as $i => $baris) {
            $kunci = $this->kunciDobel($baris['data']['nomor_bast'], $baris['data']['kode_barang'], $baris['data']['nama_spesifik']);
            if ($kunci !== null && isset($sudahAda[$kunci])) {
                $hasil[$i]['dobel'] = true;
            }
        }

        return $hasil;
    }

    /**
     * Kunci anti-dobel; null bila Nomor BAST kosong (tidak bisa dicek).
     */
    public function kunciDobel(?string $nomorBast, ?string $kodeBarang, ?string $namaSpesifik): ?string
    {
        if (blank($nomorBast)) {
            return null;
        }

        return mb_strtolower(trim($nomorBast)).'|'.mb_strtolower(trim((string) $kodeBarang)).'|'.mb_strtolower(trim((string) $namaSpesifik));
    }

    /**
     * Baca tanggal: tanggal Excel asli (angka seri) atau teks YYYY/MM/DD, YYYY-MM-DD, DD/MM/YYYY.
     *
     * @return array{0: ?string, 1: ?array{asli: string, tukar: string}, 2: ?string} [tanggal pasti, pilihan bila ambigu, galat]
     */
    private function tanggal(mixed $nilai): array
    {
        if (is_int($nilai) || is_float($nilai)) {
            if ($nilai < 20000 || $nilai > 80000) {
                return [null, null, 'Tanggal BAST tidak valid.'];
            }

            $asli = CarbonImmutable::instance(TanggalExcel::excelToDateTimeObject($nilai))->startOfDay();

            if ($asli->day <= 12 && $asli->month <= 12 && $asli->day !== $asli->month) {
                $tukar = CarbonImmutable::create($asli->year, $asli->day, $asli->month);

                return [null, ['asli' => $asli->format('Y-m-d'), 'tukar' => $tukar->format('Y-m-d')], null];
            }

            return [$asli->format('Y-m-d'), null, null];
        }

        $teks = $this->teks($nilai);
        if ($teks === null) {
            return [null, null, 'Tanggal BAST kosong.'];
        }

        foreach (['!Y/m/d', '!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y'] as $format) {
            $tanggal = DateTimeImmutable::createFromFormat($format, $teks);
            if ($tanggal !== false && $tanggal->format(ltrim($format, '!')) === $this->bakukan($teks, ltrim($format, '!'))) {
                return [$tanggal->format('Y-m-d'), null, null];
            }
        }

        return [null, null, "Tanggal BAST \"{$teks}\" tidak dikenali. Pakai format YYYY/MM/DD."];
    }

    /**
     * Samakan teks tanggal tanpa nol di depan (5/3/2026) dengan hasil format (05/03/2026) agar tanggal mustahil
     * seperti 31/02/2026 tertolak.
     */
    private function bakukan(string $teks, string $format): string
    {
        $pemisah = $format[1];
        $bagian = explode($pemisah, $teks);

        return implode($pemisah, array_map(fn (string $b): string => strlen($b) === 1 ? '0'.$b : $b, $bagian));
    }

    private function angka(mixed $nilai): ?int
    {
        if (is_int($nilai)) {
            return $nilai;
        }
        if (is_float($nilai)) {
            return fmod($nilai, 1.0) === 0.0 ? (int) $nilai : null;
        }

        $teks = $this->teks($nilai);
        if ($teks === null) {
            return null;
        }

        $teks = preg_replace('/^rp\.?\s*/i', '', str_replace(' ', '', $teks));
        $teks = preg_replace('/[.,]00$/', '', (string) $teks);

        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $teks) === 1) {
            $teks = str_replace(['.', ','], '', $teks);
        }

        return preg_match('/^\d+$/', $teks) === 1 ? (int) $teks : null;
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null || is_array($nilai)) {
            return null;
        }

        $teks = trim(preg_replace('/\s+/u', ' ', (string) $nilai));

        return $teks === '' ? null : $teks;
    }

    private function normalkan(mixed $nilai): string
    {
        return is_scalar($nilai) ? (string) preg_replace('/[^a-z]/', '', strtolower((string) $nilai)) : '';
    }

    private function label(string $kunci): string
    {
        return ucwords(str_replace('_', ' ', $kunci));
    }
}
