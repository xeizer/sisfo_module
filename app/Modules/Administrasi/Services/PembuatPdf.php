<?php

namespace App\Modules\Administrasi\Services;

use App\Models\Pengaturan;
use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Enums\KelompokPegawai;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Exceptions\CouldNotGeneratePdf;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * Membuat PDF dokumen Administrasi lewat driver PDF (Cloudflare).
 *
 * HTML berisi semua gambar sebagai base64 karena Cloudflare tidak bisa membuka URL lokal.
 * Hasil di-cache berdasarkan sidik HTML: cetakan yang sama tidak memanggil Cloudflare lagi,
 * dan perubahan kop/pejabat otomatis menghasilkan PDF baru. Batas laju Cloudflare dicoba ulang.
 */
class PembuatPdf
{
    /** Jeda (detik) sebelum tiap percobaan ulang saat terkena batas laju Cloudflare. */
    public const array JEDA_COBA_ULANG = [4, 8];

    /** Lama cache PDF (detik). */
    public const int LAMA_CACHE = 86400;

    /** Baris daftar hadir per halaman, dan maksimum baris di halaman yang memuat tanda tangan. */
    public const int BARIS_PER_HALAMAN = 14;

    public const int BARIS_DENGAN_TTD = 10;

    /** Tinggi maksimum logo/scan di PDF (piksel) agar ukuran berkas kecil. */
    private const int UKURAN_GAMBAR = 300;

    public const string KOP_BARIS_1 = 'administrasi.kop.baris_1';

    public const string KOP_BARIS_2 = 'administrasi.kop.baris_2';

    public const string KOP_BARIS_3 = 'administrasi.kop.baris_3';

    public const string KOP_BARIS_4 = 'administrasi.kop.baris_4';

    /** Jalur logo unggahan (disk public); kosong = logo bawaan. */
    public const string KOP_LOGO_KIRI = 'administrasi.kop.logo_kiri';

    public const string KOP_LOGO_KANAN = 'administrasi.kop.logo_kanan';

    /** Isi bawaan baris kop bila belum diatur. */
    public const array KOP_BAWAAN = [
        self::KOP_BARIS_1 => 'PEMERINTAH PROVINSI KALIMANTAN BARAT',
        self::KOP_BARIS_2 => 'SMK NEGERI 7 PONTIANAK',
        self::KOP_BARIS_3 => 'Jalan Tanjung Raya II Pontianak Timur, Kalimantan Barat 78232',
        self::KOP_BARIS_4 => 'Laman: smkn7ptk.sch.id  Pos-el: surat@smkn7ptk.sch.id  NPSN 30107398',
    ];

    public function __construct(
        private HariEfektif $hariEfektif,
        private SusunanGuru $susunanGuru,
    ) {}

    /**
     * Isi PDF dokumen (biner).
     *
     * @param  array{bulan?: CarbonImmutable, kelompok?: list<KelompokPegawai>}  $opsi  khusus Daftar Hadir Guru
     *
     * @throws CouldNotGeneratePdf bila tetap gagal setelah percobaan ulang
     */
    public function buat(DokumenCetak $dokumen, bool $pakaiScan = false, array $opsi = []): string
    {
        $html = $this->html($dokumen, $pakaiScan, $opsi);

        foreach ([0, ...self::JEDA_COBA_ULANG] as $percobaan => $jeda) {
            if ($jeda > 0) {
                Sleep::for($jeda)->seconds();
            }

            try {
                return Pdf::html($html)
                    ->orientation($dokumen->mendatar() ? Orientation::Landscape : Orientation::Portrait)
                    ->format('a4')
                    ->cache(self::LAMA_CACHE)
                    ->generatePdfContent();
            } catch (CouldNotGeneratePdf $galat) {
                if (! $this->terkenaBatasLaju($galat) || $percobaan === count(self::JEDA_COBA_ULANG)) {
                    throw $galat;
                }
            }
        }

        throw new \LogicException('Tidak terjangkau.');
    }

    /**
     * HTML lengkap dokumen, siap dikirim ke driver PDF.
     *
     * @param  array{bulan?: CarbonImmutable, kelompok?: list<KelompokPegawai>}  $opsi
     */
    public function html(DokumenCetak $dokumen, bool $pakaiScan = false, array $opsi = []): string
    {
        return view('administrasi::pdf.'.$dokumen->value, [
            'kop' => $this->kop(),
            'pejabat' => $this->pejabat($dokumen->penandaTangan(), $pakaiScan),
            'rombel' => $dokumen === DokumenCetak::BukuPiket ? $this->rombelKelas() : [],
            ...($dokumen === DokumenCetak::DaftarHadirGuru ? $this->dataDaftarHadir($opsi) : []),
            ...($dokumen === DokumenCetak::DaftarKodeGuru ? ['guru' => $this->susunanGuru->daftarKode()] : []),
        ])->render();
    }

    /**
     * Data Daftar Hadir Guru: hari efektif bulan itu dan baris per kelompok, sudah dipotong per halaman.
     *
     * @param  array{bulan?: CarbonImmutable, kelompok?: list<KelompokPegawai>}  $opsi
     * @return array{bulan: CarbonImmutable, tahunPelajaran: string, hari: list<CarbonImmutable>, kelompok: list<array{judul: string, halaman: list<array<int, array{nama: string, nip: ?string}>>}>}
     */
    public function dataDaftarHadir(array $opsi): array
    {
        $bulan = ($opsi['bulan'] ?? CarbonImmutable::now(config('sisfo.zona_waktu')))->startOfMonth();
        $kelompok = $opsi['kelompok'] ?? KelompokPegawai::cases();
        $tahunAwal = $bulan->month >= 7 ? $bulan->year : $bulan->year - 1;

        $daftar = [];
        foreach ($this->susunanGuru->menurutKelompok($kelompok) as $kode => $baris) {
            if ($baris === []) {
                continue;
            }
            $daftar[] = [
                'judul' => KelompokPegawai::from($kode)->judul(),
                'halaman' => $this->potongHalaman($baris),
            ];
        }

        return [
            'bulan' => $bulan,
            'tahunPelajaran' => $tahunAwal.'/'.($tahunAwal + 1),
            'hari' => $this->hariEfektif->dalamBulan($bulan),
            'kelompok' => $daftar,
        ];
    }

    /**
     * Potong baris per halaman (indeks asli dipertahankan untuk nomor urut). Halaman terakhir
     * memuat tanda tangan, jadi barisnya dibatasi agar tanda tangan tidak terlempar sendirian;
     * bila sisa baris terlalu banyak, sisa itu dibagi rata ke dua halaman.
     *
     * @template T
     *
     * @param  list<T>  $baris
     * @return list<array<int, T>>
     */
    public function potongHalaman(array $baris): array
    {
        $halaman = array_chunk($baris, self::BARIS_PER_HALAMAN, true);
        $terakhir = array_pop($halaman) ?? [];

        if (count($terakhir) > self::BARIS_DENGAN_TTD) {
            $separuh = (int) ceil(count($terakhir) / 2);
            $halaman[] = array_slice($terakhir, 0, $separuh, true);
            $terakhir = array_slice($terakhir, $separuh, null, true);
        }
        $halaman[] = $terakhir;

        return $halaman;
    }

    /**
     * Isi kop surat: empat baris teks dan dua logo (base64).
     *
     * @return array{baris: list<string>, logoKiri: ?string, logoKanan: ?string}
     */
    public function kop(): array
    {
        $baris = [];
        foreach (self::KOP_BAWAAN as $kunci => $bawaan) {
            $baris[] = Pengaturan::ambil($kunci) ?? $bawaan;
        }

        return [
            'baris' => $baris,
            'logoKiri' => $this->gambarBase64($this->jalurLogo(self::KOP_LOGO_KIRI, public_path('images/Logo_Pemda_Kalbar.png'))),
            'logoKanan' => $this->gambarBase64($this->jalurLogo(self::KOP_LOGO_KANAN, $this->jalurLogoSekolah())),
        ];
    }

    /**
     * Pejabat penanda tangan menurut kode jabatan. Jabatan tanpa GTK tetap ada (nama kosong → dicetak titik-titik).
     *
     * @param  list<string>  $kode
     * @return array<string, array{jabatan: string, nama: ?string, nip: ?string, scan: ?string}>
     */
    public function pejabat(array $kode, bool $pakaiScan): array
    {
        $tersimpan = PenandaTangan::query()->with('gtk')->whereIn('kode', $kode)->get()->keyBy('kode');

        $hasil = [];
        foreach ($kode as $satu) {
            $penanda = $tersimpan->get($satu);
            $scan = $pakaiScan && filled($penanda?->ttd_scan) && Storage::disk(PenandaTangan::DISK_SCAN)->exists($penanda->ttd_scan)
                ? $this->gambarBase64(Storage::disk(PenandaTangan::DISK_SCAN)->path($penanda->ttd_scan))
                : null;

            $hasil[$satu] = [
                'jabatan' => $penanda->jabatan ?? str($satu)->replace('-', ' ')->title()->toString(),
                'nama' => $penanda?->gtk?->nama_lengkap,
                'nip' => $penanda?->gtk?->nip,
                'scan' => $scan,
            ];
        }

        return $hasil;
    }

    /**
     * Nama rombel kelas pada semester aktif, urut abjad, dipecah jadi tingkat | jurusan | huruf.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function rombelKelas(): array
    {
        $semester = Semester::query()->where('aktif', true)->max('semester_id');
        if ($semester === null) {
            return [];
        }

        return Rombel::query()
            ->where('semester_id', $semester)
            ->where('aktif', true)
            ->where('jenis_rombel', 1)
            ->orderBy('nama')
            ->pluck('nama')
            ->map(function (string $nama): array {
                $bagian = preg_split('/\s+/', trim(str_replace('.', '', $nama)), 3) ?: [];

                return [$bagian[0] ?? '', $bagian[1] ?? '', $bagian[2] ?? ''];
            })
            ->all();
    }

    private function terkenaBatasLaju(CouldNotGeneratePdf $galat): bool
    {
        return str_contains($galat->getMessage(), 'Rate limit') || str_contains($galat->getMessage(), '"code":2001');
    }

    private function jalurLogo(string $kunci, string $bawaan): string
    {
        $jalur = Pengaturan::ambil($kunci);

        return filled($jalur) && Storage::disk('public')->exists($jalur) ? Storage::disk('public')->path($jalur) : $bawaan;
    }

    private function jalurLogoSekolah(): string
    {
        $jalur = Pengaturan::ambil(Pengaturan::LOGO);

        return filled($jalur) && Storage::disk('public')->exists($jalur) ? Storage::disk('public')->path($jalur) : public_path('images/logo.png');
    }

    /**
     * Data URI gambar, diperkecil (bila GD tersedia) agar PDF ringan. Null bila berkas tidak ada.
     */
    private function gambarBase64(string $jalur): ?string
    {
        if (! is_file($jalur)) {
            return null;
        }

        $isi = file_get_contents($jalur);
        $info = @getimagesizefromstring($isi);
        if ($info === false) {
            return null;
        }

        if (function_exists('imagecreatefromstring') && max($info[0], $info[1]) > self::UKURAN_GAMBAR) {
            $kecil = $this->perkecil($isi, $info[0], $info[1]);
            if ($kecil !== null) {
                return 'data:image/png;base64,'.base64_encode($kecil);
            }
        }

        return 'data:'.$info['mime'].';base64,'.base64_encode($isi);
    }

    private function perkecil(string $isi, int $lebar, int $tinggi): ?string
    {
        $asal = @imagecreatefromstring($isi);
        if ($asal === false) {
            return null;
        }

        $skala = self::UKURAN_GAMBAR / max($lebar, $tinggi);
        $hasil = imagescale($asal, max(1, (int) round($lebar * $skala)), max(1, (int) round($tinggi * $skala)), IMG_BICUBIC);
        if ($hasil === false) {
            return null;
        }

        imagesavealpha($hasil, true);
        ob_start();
        imagepng($hasil, null, 9);

        return ob_get_clean() ?: null;
    }
}
