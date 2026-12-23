<?php

namespace App\Modules\Administrasi\Services;

use App\Modules\Administrasi\Enums\KelompokPegawai;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Illuminate\Support\Collection;

/**
 * Susunan GTK aktif untuk Daftar Hadir Guru: dikelompokkan menurut status kepegawaian,
 * lalu diurutkan Kepala Sekolah → Waka → Kajur → Wali Kelas → guru lain → staf TU.
 * Rangkap jabatan memakai peringkat tertinggi.
 */
class SusunanGuru
{
    private const int PERINGKAT_KEPALA = 1;

    private const int PERINGKAT_WALI_KELAS = 4;

    private const int PERINGKAT_GURU = 5;

    private const int PERINGKAT_TENDIK = 6;

    /**
     * Baris daftar hadir per kelompok yang diminta, urut sesuai jabatan.
     *
     * @param  list<KelompokPegawai>  $kelompok
     * @return array<string, list<array{nama: string, nip: ?string}>>
     */
    public function menurutKelompok(array $kelompok): array
    {
        $tersusun = $this->gtkTersusun();
        $hasil = [];

        foreach ($kelompok as $satu) {
            $hasil[$satu->value] = $tersusun
                ->filter(fn (array $baris): bool => $baris['kelompok'] === $satu)
                ->map(fn (array $baris): array => ['nama' => $baris['nama'], 'nip' => $baris['nip']])
                ->values()
                ->all();
        }

        return $hasil;
    }

    /**
     * Jumlah GTK aktif per kelompok.
     *
     * @return array<string, int>
     */
    public function jumlahPerKelompok(): array
    {
        $jumlah = array_fill_keys(array_map(fn (KelompokPegawai $k): string => $k->value, KelompokPegawai::cases()), 0);

        foreach (Gtk::query()->yangAktif()->pluck('status_kepegawaian') as $status) {
            $jumlah[KelompokPegawai::dariStatus($status)->value]++;
        }

        return $jumlah;
    }

    /**
     * GTK aktif yang punya kode guru, urut kode secara alami (2 sebelum 10), tanpa membedakan huruf besar/kecil.
     *
     * @return list<array{kode: string, nama: string, nip: ?string, jabatan: ?string}>
     */
    public function daftarKode(): array
    {
        return Gtk::query()->yangAktif()->whereNotNull('kode_guru')->where('kode_guru', '!=', '')->get()
            ->sort(fn (Gtk $a, Gtk $b): int => strnatcasecmp($a->kode_guru, $b->kode_guru) ?: strcmp($a->nama, $b->nama))
            ->map(fn (Gtk $gtk): array => [
                'kode' => $gtk->kode_guru,
                'nama' => $gtk->nama_lengkap,
                'nip' => self::formatNip($gtk->nip),
                'jabatan' => $gtk->jabatan_ptk,
            ])
            ->values()
            ->all();
    }

    /**
     * Nama untuk daftar hadir: nama huruf besar, gelar tetap seperti tertulis.
     */
    public static function namaTampil(Gtk $gtk): string
    {
        $bagian = explode(',', (string) $gtk->nama, 2);
        $nama = mb_strtoupper(trim($bagian[0]));
        $gelarDepan = trim((string) $gtk->gelar_depan);
        $gelarBelakang = trim((string) $gtk->gelar_belakang);

        if ($gelarDepan === '' && $gelarBelakang === '') {
            return $nama.(isset($bagian[1]) ? ','.$bagian[1] : '');
        }

        return trim($gelarDepan.' '.$nama).($gelarBelakang !== '' ? ', '.$gelarBelakang : '');
    }

    /**
     * NIP 18 digit dengan spasi baku: 19670115 199102 2 003. Selain itu ditampilkan apa adanya.
     */
    public static function formatNip(?string $nip): ?string
    {
        $angka = preg_replace('/\D/', '', (string) $nip);
        if ($angka === '') {
            return null;
        }

        return strlen($angka) === 18
            ? substr($angka, 0, 8).' '.substr($angka, 8, 6).' '.substr($angka, 14, 1).' '.substr($angka, 15, 3)
            : trim((string) $nip);
    }

    /**
     * @return Collection<int, array{kelompok: KelompokPegawai, nama: string, nip: ?string}>
     */
    private function gtkTersusun(): Collection
    {
        $pejabat = [];
        foreach (PenandaTangan::query()->whereNotNull('ptk_id')->get() as $satu) {
            $peringkat = $satu->golongan->peringkat();
            if ($peringkat === null) {
                continue;
            }
            $lama = $pejabat[$satu->ptk_id] ?? null;
            if ($lama === null || [$peringkat, $satu->urutan] < $lama) {
                $pejabat[$satu->ptk_id] = [$peringkat, $satu->urutan];
            }
        }

        $semester = Semester::query()->where('aktif', true)->max('semester_id');
        $waliKelas = $semester === null ? [] : array_flip(Rombel::query()
            ->where('semester_id', $semester)
            ->where('aktif', true)
            ->where('jenis_rombel', 1)
            ->whereNotNull('ptk_id')
            ->pluck('ptk_id')
            ->all());

        return Gtk::query()->yangAktif()->get()
            ->map(function (Gtk $gtk) use ($pejabat, $waliKelas): array {
                [$peringkat, $urutan] = $pejabat[$gtk->ptk_id] ?? [null, PHP_INT_MAX];

                if (strcasecmp(trim((string) $gtk->jabatan_ptk), 'Kepala Sekolah') === 0 || strcasecmp(trim((string) $gtk->jenis_ptk), 'Kepala Sekolah') === 0) {
                    $peringkat = self::PERINGKAT_KEPALA;
                }
                $peringkat ??= match (true) {
                    isset($waliKelas[$gtk->ptk_id]) => self::PERINGKAT_WALI_KELAS,
                    str_contains(strtolower((string) $gtk->jenis_ptk), 'tenaga kependidikan') => self::PERINGKAT_TENDIK,
                    default => self::PERINGKAT_GURU,
                };

                return [
                    'kelompok' => KelompokPegawai::dariStatus($gtk->status_kepegawaian),
                    'nama' => self::namaTampil($gtk),
                    'nip' => self::formatNip($gtk->nip),
                    'kunci' => [$peringkat, $urutan, mb_strtoupper((string) $gtk->nama)],
                ];
            })
            ->sort(fn (array $a, array $b): int => $a['kunci'] <=> $b['kunci'])
            ->values();
    }
}
