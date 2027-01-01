<?php

namespace App\Modules\Home\Services;

use App\Models\Pengaturan;
use App\Modules\Admin\Models\Berita;
use App\Modules\Admin\Models\Pengumuman;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Data halaman publik sekolah: gabungan profil (Admin → Profil Sekolah), Dapodik, dan Data Master.
 * Hanya jumlah dan nama kepala sekolah yang diambil dari data orang; tidak ada data pribadi.
 * Berita dan pengumuman dibaca dari modul Admin (pemilik datanya); nama penulis tidak pernah ditampilkan.
 */
class DataBeranda
{
    private const string KUNCI_CACHE_STATISTIK = 'home.statistik';

    private const int DETIK_CACHE_STATISTIK = 600;

    private const string KUNCI_CACHE_SARANA = 'home.sarana';

    public function sekolah(): ?Sekolah
    {
        return Sekolah::query()->first();
    }

    /**
     * Jumlah siswa aktif, GTK aktif, rombel kelas, dan program keahlian semester aktif (cache 10 menit).
     * Program keahlian dihitung per kelompok jurusan; jurusan tanpa kelompok tidak dihitung.
     *
     * @return array{siswa: int, gtk: int, rombel: int, program: int}
     */
    public function statistik(): array
    {
        return Cache::remember(self::KUNCI_CACHE_STATISTIK, self::DETIK_CACHE_STATISTIK, fn (): array => [
            'siswa' => Siswa::query()->yangAktif()->count(),
            'gtk' => Gtk::query()->yangAktif()->count(),
            'rombel' => $this->rombelKelasAktif()->count(),
            'program' => count(array_filter(array_column($this->programKeahlian(), 'kode'))),
        ]);
    }

    /**
     * Jumlah unit aktif per kategori Sarpras yang dipilih tampil di beranda (cache 10 menit).
     * Hanya angka agregat; kategori dengan 0 unit tidak ikut.
     *
     * @return list<array{nama: string, jumlah: int}>
     */
    public function sarana(): array
    {
        return Cache::remember(self::KUNCI_CACHE_SARANA, self::DETIK_CACHE_STATISTIK, function (): array {
            $hasil = [];

            foreach (Kategori::query()->where('tampil_beranda', true)->where('aktif', true)->orderBy('urutan')->orderBy('nama')->get(['id', 'nama']) as $kategori) {
                $jumlah = (int) Unit::query()->yangAktif()
                    ->whereHas('barang.kategori', fn (Builder $kueri) => $kueri->whereKey($kategori->id))
                    ->sum('jumlah');

                if ($jumlah > 0) {
                    $hasil[] = ['nama' => $kategori->nama, 'jumlah' => $jumlah];
                }
            }

            return $hasil;
        });
    }

    /**
     * Kepala sekolah aktif dari Data Master (nama_lengkap sudah memuat gelar lokal).
     */
    public function kepalaSekolah(): ?Gtk
    {
        return Gtk::query()->yangAktif()->where('jenis_ptk', 'Kepala Sekolah')->orderBy('nama')->first();
    }

    /**
     * Program keahlian yang punya rombel kelas di semester aktif. Jurusan dengan kelompok yang sama
     * digabung; jurusan tanpa kelompok tampil sendiri. Nama, deskripsi, foto, dan logo bisa diatur di Profil.
     *
     * @return list<array{kunci: string, kode: ?string, nama: string, nama_dapodik: string, deskripsi: ?string, foto: ?string, logo: ?string, rombel: int}>
     */
    public function programKeahlian(): array
    {
        $profil = $this->profilProgramKeahlian();

        $jumlahRombel = $this->rombelKelasAktif()
            ->whereNotNull('jurusan_id')
            ->pluck('jurusan_id')
            ->countBy();

        return Jurusan::query()
            ->whereIn('jurusan_id', $jumlahRombel->keys())
            ->orderBy('nama')
            ->get(['jurusan_id', 'nama', 'kelompok'])
            ->groupBy(fn (Jurusan $jurusan): string => filled($jurusan->kelompok) ? $jurusan->kelompok : 'jurusan:'.$jurusan->jurusan_id)
            ->map(function ($daftar, string $kunci) use ($jumlahRombel, $profil): array {
                // Nama Dapodik: jurusan dengan rombel terbanyak di kelompok ini (biasanya nama kurikulum terbaru).
                $utama = $daftar->sortByDesc(fn (Jurusan $jurusan): int => (int) $jumlahRombel[$jurusan->jurusan_id])->first();
                $atur = $profil[$kunci] ?? [];

                return [
                    'kunci' => $kunci,
                    'kode' => str_starts_with($kunci, 'jurusan:') ? null : $kunci,
                    'nama' => filled($atur['nama'] ?? null) ? $atur['nama'] : $utama->nama,
                    'nama_dapodik' => $utama->nama,
                    'deskripsi' => filled($atur['deskripsi'] ?? null) ? $atur['deskripsi'] : null,
                    'foto' => filled($atur['foto'] ?? null) ? asset('storage/'.$atur['foto']) : null,
                    'logo' => filled($atur['logo'] ?? null) ? asset('storage/'.$atur['logo']) : null,
                    'rombel' => (int) $daftar->sum(fn (Jurusan $jurusan): int => (int) $jumlahRombel[$jurusan->jurusan_id]),
                ];
            })
            ->sortBy('nama')
            ->values()
            ->all();
    }

    /**
     * Isi Profil → Program Keahlian yang tersimpan.
     *
     * @return array<string, array{nama?: ?string, deskripsi?: ?string, foto?: ?string, logo?: ?string}>
     */
    public function profilProgramKeahlian(): array
    {
        $json = json_decode((string) Pengaturan::ambil(Pengaturan::PROGRAM_KEAHLIAN), true);

        return is_array($json) ? $json : [];
    }

    /**
     * Galeri tersimpan (jalur berkas), entri yang rusak dibuang.
     *
     * @return list<array{foto: string, keterangan: ?string}>
     */
    public function galeriTersimpan(): array
    {
        $json = json_decode((string) Pengaturan::ambil(Pengaturan::GALERI), true);

        if (! is_array($json)) {
            return [];
        }

        return array_values(array_map(
            fn (array $item): array => ['foto' => $item['foto'], 'keterangan' => filled($item['keterangan'] ?? null) ? (string) $item['keterangan'] : null],
            array_filter($json, fn (mixed $item): bool => is_array($item) && is_string($item['foto'] ?? null) && $item['foto'] !== ''),
        ));
    }

    /**
     * Galeri untuk halaman publik, berurutan.
     *
     * @return list<array{url: string, keterangan: ?string}>
     */
    public function galeri(): array
    {
        return array_map(
            fn (array $item): array => ['url' => asset('storage/'.$item['foto']), 'keterangan' => $item['keterangan']],
            $this->galeriTersimpan(),
        );
    }

    /**
     * Alamat untuk ditampilkan: alamat tampilan dari Profil, atau alamat Dapodik yang dirapikan.
     */
    public function alamat(): ?string
    {
        $alamat = Pengaturan::ambil(Pengaturan::ALAMAT_TAMPILAN);

        return filled($alamat) ? $alamat : $this->alamatDapodik();
    }

    /**
     * Alamat dari Dapodik, dirapikan (huruf kapital semua dijadikan Title Case, awalan "Prov." dibuang).
     */
    public function alamatDapodik(): ?string
    {
        $sekolah = $this->sekolah();

        if (! $sekolah) {
            return null;
        }

        $rapikan = fn (?string $teks): ?string => filled($teks) && $teks === Str::upper($teks) ? Str::title(Str::lower($teks)) : $teks;

        $bagian = array_filter([
            $rapikan($sekolah->alamat_jalan),
            $sekolah->desa_kelurahan,
            $sekolah->kecamatan,
            $sekolah->kabupaten_kota,
            trim(preg_replace('/^Prov\.\s*/i', '', (string) $sekolah->provinsi).' '.$sekolah->kode_pos),
        ], 'filled');

        return $bagian === [] ? null : implode(', ', $bagian);
    }

    /**
     * Telepon kantor: isian Profil, atau telepon Dapodik.
     */
    public function telepon(): ?string
    {
        $telepon = Pengaturan::ambil(Pengaturan::TELEPON);

        return filled($telepon) ? $telepon : $this->sekolah()?->nomor_telepon;
    }

    /**
     * Email sekolah: isian Profil, atau email Dapodik.
     */
    public function email(): ?string
    {
        $email = Pengaturan::ambil(Pengaturan::EMAIL);

        return filled($email) ? $email : $this->sekolah()?->email;
    }

    /**
     * Tautan wa.me dari isian WhatsApp. Nomor 08… diubah ke 628…; selain nomor Indonesia yang wajar
     * (diawali 62, 10–15 digit) dianggap tidak sah sehingga tombol tidak ditampilkan.
     */
    public function tautanWhatsapp(): ?string
    {
        $nomor = preg_replace('/\D/', '', (string) Pengaturan::ambil(Pengaturan::WHATSAPP));

        if (str_starts_with($nomor, '0')) {
            $nomor = '62'.substr($nomor, 1);
        }

        if (! preg_match('/^62\d{8,13}$/', $nomor)) {
            return null;
        }

        $pesan = 'Halo, saya ingin bertanya tentang '.Pengaturan::ambil(Pengaturan::NAMA_SEKOLAH).'.';

        return 'https://wa.me/'.$nomor.'?text='.rawurlencode($pesan);
    }

    /**
     * Tautan Google Maps: isian Lokasi peta di Profil, atau koordinat Dapodik.
     */
    public function tautanPeta(): ?string
    {
        $isian = (string) Pengaturan::ambil(Pengaturan::PETA);

        if ($isian !== '' && ($url = $this->urlLokasiPeta($isian)) !== null) {
            return $url;
        }

        $sekolah = $this->sekolah();

        return $sekolah ? $this->urlKoordinat((string) $sekolah->lintang, (string) $sekolah->bujur) : null;
    }

    /**
     * Ubah isian Lokasi peta menjadi URL. Diterima: link Google Maps (https, domain diizinkan)
     * atau koordinat "lintang, bujur". Selain itu null. Dipakai juga untuk validasi di Admin.
     */
    public function urlLokasiPeta(string $isian): ?string
    {
        $isian = trim($isian);

        if (preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $isian, $cocok)) {
            return $this->urlKoordinat($cocok[1], $cocok[2]);
        }

        if (strlen($isian) > 500 || ! filter_var($isian, FILTER_VALIDATE_URL)) {
            return null;
        }

        $bagian = parse_url($isian);

        if (($bagian['scheme'] ?? '') !== 'https' || isset($bagian['port']) || isset($bagian['user']) || isset($bagian['pass'])) {
            return null;
        }

        $host = strtolower($bagian['host'] ?? '');
        $jalur = $bagian['path'] ?? '';
        $jalurMaps = $jalur === '/maps' || str_starts_with($jalur, '/maps/');

        $diizinkan = match (true) {
            in_array($host, ['maps.app.goo.gl', 'maps.google.com', 'maps.google.co.id'], true) => true,
            $host === 'goo.gl' => $jalurMaps,
            in_array($host, ['google.com', 'www.google.com', 'google.co.id', 'www.google.co.id'], true) => $jalurMaps,
            default => false,
        };

        return $diizinkan ? $isian : null;
    }

    /**
     * URL pencarian Google Maps dari koordinat; null bila kosong, 0,0, atau di luar batas.
     */
    private function urlKoordinat(string $lintang, string $bujur): ?string
    {
        if (! is_numeric($lintang) || ! is_numeric($bujur)) {
            return null;
        }

        $lintang = (float) $lintang;
        $bujur = (float) $bujur;

        if (abs($lintang) > 90 || abs($bujur) > 180 || ($lintang === 0.0 && $bujur === 0.0)) {
            return null;
        }

        return 'https://www.google.com/maps?q='.$lintang.','.$bujur;
    }

    /**
     * Teks bebas menjadi daftar paragraf/baris (baris kosong dibuang).
     *
     * @return list<string>
     */
    public function baris(?string $teks): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/', (string) $teks) ?: []),
            fn (string $baris): bool => $baris !== '',
        ));
    }

    /**
     * Tautan media sosial yang diisi.
     *
     * @return array<string, string> label => url
     */
    public function mediaSosial(): array
    {
        $hasil = [];

        foreach (Pengaturan::MEDIA_SOSIAL as $kunci => $label) {
            if (filled($url = Pengaturan::ambil($kunci))) {
                $hasil[$label] = $url;
            }
        }

        return $hasil;
    }

    /**
     * Layanan digital: modul Saya dan modul lain (yang belum jadi ditandai segera).
     *
     * @return list<array{nama: string, deskripsi: string, url: string, segera: bool}>
     */
    public function layanan(): array
    {
        $layanan = [
            ['nama' => 'Saya', 'deskripsi' => 'Akun dan profil pengguna.', 'url' => route('saya.profil'), 'segera' => false],
            ['nama' => 'Administrasi', 'deskripsi' => 'Persuratan dan dokumen administrasi sekolah.', 'url' => route('administrasi.beranda'), 'segera' => false],
            ['nama' => 'Sarana Prasarana', 'deskripsi' => 'Inventaris barang dan sarana sekolah.', 'url' => route('sarpras.beranda'), 'segera' => false],
        ];

        foreach (config('sisfo.modul_segera', []) as $kode => $modul) {
            $layanan[] = ['nama' => $modul['nama'], 'deskripsi' => $modul['deskripsi'], 'url' => route('segera.'.$kode), 'segera' => true];
        }

        return $layanan;
    }

    /**
     * Berita terbit terbaru untuk beranda dan "Berita lainnya".
     *
     * @return Collection<int, Berita>
     */
    public function beritaTerbaru(int $jumlah, ?int $kecualiId = null): Collection
    {
        return Berita::query()
            ->terbit()
            ->when($kecualiId, fn (Builder $query) => $query->whereKeyNot($kecualiId))
            ->latest('terbit_pada')
            ->latest('id')
            ->limit($jumlah)
            ->get();
    }

    /**
     * Pengumuman yang sedang berlaku, yang penting di atas.
     *
     * @return Collection<int, Pengumuman>
     */
    public function pengumumanTerbaru(int $jumlah): Collection
    {
        return Pengumuman::query()
            ->berlaku()
            ->orderByDesc('penting')
            ->latest('terbit_pada')
            ->latest('id')
            ->limit($jumlah)
            ->get();
    }

    /**
     * Pengumuman penting terbaru yang masih berlaku, untuk pita kuning di atas halaman.
     */
    public function pitaPenting(): ?Pengumuman
    {
        return Pengumuman::query()->berlaku()->where('penting', true)->latest('terbit_pada')->latest('id')->first();
    }

    /**
     * Data bersama layout Home untuk halaman selain beranda (berita, pengumuman).
     *
     * @return array{sekolah: ?Sekolah, mediaSosial: array<string, string>, tautanWhatsapp: ?string, labelWhatsapp: string, menu: list<array{label: string, href: string}>}
     */
    public function tataLetak(): array
    {
        $adaKontak = $this->sekolah() || $this->alamat() || $this->telepon() || $this->email() || $this->tautanWhatsapp();

        return [
            'sekolah' => $this->sekolah(),
            'mediaSosial' => $this->mediaSosial(),
            'tautanWhatsapp' => $this->tautanWhatsapp(),
            'labelWhatsapp' => Pengaturan::ambil(Pengaturan::LABEL_WHATSAPP) ?? 'WhatsApp',
            'menu' => array_values(array_filter([
                ['label' => 'Beranda', 'href' => route('home')],
                Berita::query()->terbit()->exists() ? ['label' => 'Berita', 'href' => route('home.berita')] : null,
                Pengumuman::query()->berlaku()->exists() ? ['label' => 'Pengumuman', 'href' => route('home.pengumuman')] : null,
                $adaKontak ? ['label' => 'Kontak', 'href' => route('home').'#kontak'] : null,
            ])),
        ];
    }

    /**
     * Rombel kelas semester aktif yang masih ada di Dapodik.
     *
     * @return Builder<Rombel>
     */
    private function rombelKelasAktif(): Builder
    {
        return Rombel::query()
            ->where('semester_id', Semester::query()->where('aktif', true)->value('semester_id'))
            ->where('jenis_rombel', Rombel::JENIS_KELAS)
            ->where('aktif', true);
    }
}
