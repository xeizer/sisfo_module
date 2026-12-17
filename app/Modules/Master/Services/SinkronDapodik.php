<?php

namespace App\Modules\Master\Services;

use App\Modules\Master\Exceptions\DapodikException;
use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\LogSync;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sinkron data master dari Dapodik: ambil semua endpoint, periksa kewajaran,
 * lalu tulis dalam satu transaksi. Kolom lokal dan tabel users tidak disentuh.
 */
class SinkronDapodik
{
    /**
     * Batas penurunan jumlah GTK/siswa aktif sebelum sync dibatalkan (0.3 = 30%).
     */
    public const float BATAS_PENURUNAN = 0.3;

    /**
     * Jumlah baris per query upsert, agar tetap di bawah batas binding database.
     */
    private const int UKURAN_POTONGAN = 500;

    /**
     * Jenis rombel Dapodik yang disimpan.
     *
     * @var list<string>
     */
    private const array JENIS_ROMBEL_DISIMPAN = [Rombel::JENIS_KELAS, Rombel::JENIS_EKSKUL];

    private Carbon $waktuSync;

    /**
     * Jalankan sync lengkap untuk satu semester.
     *
     * @return array<string, array<string, int>> Ringkasan per jenis data.
     *
     * @throws DapodikException
     */
    public function jalankan(string $semesterId, ?int $userId = null, bool $paksa = false): array
    {
        if (preg_match('/^\d{4}[12]$/', $semesterId) !== 1) {
            throw new DapodikException('Kode semester tidak valid. Contoh: 20261 untuk 2026/2027 Ganjil.');
        }

        $koneksi = KoneksiDapodik::query()->first()
            ?? throw new DapodikException('Koneksi Dapodik belum diatur. Atur di Admin → Pengaturan → Koneksi Dapodik, atau jalankan: php artisan master:koneksi-dapodik');

        $kunci = Cache::lock('master:sinkron-dapodik', 600);

        if (! $kunci->get()) {
            throw new DapodikException('Sync lain sedang berjalan. Tunggu sampai selesai.');
        }

        $this->waktuSync = now();
        $log = LogSync::create([
            'user_id' => $userId,
            'mulai_at' => $this->waktuSync,
            'status' => 'berjalan',
        ]);

        try {
            $data = $this->ambilSemua(new DapodikClient($koneksi), $semesterId);
            $this->periksaKewajaran($data, $koneksi, $paksa);

            $ringkasan = DB::transaction(fn (): array => $this->simpan($data, $semesterId));

            $log->update(['status' => 'berhasil', 'selesai_at' => now(), 'ringkasan' => $ringkasan]);

            return $ringkasan;
        } catch (DapodikException $exception) {
            $log->update([
                'status' => $exception->dibatalkan ? 'dibatalkan' : 'gagal',
                'selesai_at' => now(),
                'pesan_error' => $exception->getMessage(),
            ]);

            throw $exception;
        } catch (Throwable $exception) {
            $this->laporkan($exception);

            $pesan = 'Terjadi kesalahan tak terduga saat sync. Detailnya tercatat di log aplikasi.';
            $log->update(['status' => 'gagal', 'selesai_at' => now(), 'pesan_error' => $pesan]);

            throw new DapodikException($pesan, previous: $exception);
        } finally {
            $kunci->release();
        }
    }

    /**
     * Ambil semua endpoint sebelum ada yang ditulis ke database.
     *
     * @return array{sekolah: array<string, mixed>, gtk: list<array<string, mixed>>, pengguna: list<array<string, mixed>>, rombel: list<array<string, mixed>>, siswa: list<array<string, mixed>>}
     *
     * @throws DapodikException
     */
    private function ambilSemua(DapodikClient $client, string $semesterId): array
    {
        $parameter = ['semester_id' => $semesterId];

        $sekolah = $client->ambil('getSekolah', $parameter);

        if (array_is_list($sekolah) || ! isset($sekolah['sekolah_id'])) {
            throw new DapodikException('Data sekolah dari Dapodik tidak dikenali.');
        }

        $daftar = [];

        foreach (['gtk' => 'getGtk', 'pengguna' => 'getPengguna', 'rombel' => 'getRombonganBelajar', 'siswa' => 'getPesertaDidik'] as $jenis => $endpoint) {
            $rows = $client->ambil($endpoint, $parameter);

            if (! array_is_list($rows)) {
                throw new DapodikException("Daftar dari {$endpoint} tidak dikenali.");
            }

            $daftar[$jenis] = $rows;
        }

        return ['sekolah' => $sekolah, ...$daftar];
    }

    /**
     * Rem pengaman sebelum menulis: NPSN harus cocok, daftar tidak boleh kosong,
     * dan jumlah GTK/siswa tidak boleh turun drastis kecuali dipaksa.
     *
     * @param  array{sekolah: array<string, mixed>, gtk: list<array<string, mixed>>, pengguna: list<array<string, mixed>>, rombel: list<array<string, mixed>>, siswa: list<array<string, mixed>>}  $data
     *
     * @throws DapodikException
     */
    private function periksaKewajaran(array $data, KoneksiDapodik $koneksi, bool $paksa): void
    {
        $npsnDapodik = $this->teks($data['sekolah']['npsn'] ?? null);

        if ($npsnDapodik !== $koneksi->npsn) {
            throw new DapodikException("NPSN dari Dapodik ({$npsnDapodik}) tidak sama dengan NPSN di pengaturan koneksi ({$koneksi->npsn}).");
        }

        foreach (['gtk' => 'GTK', 'rombel' => 'rombel', 'siswa' => 'siswa'] as $jenis => $label) {
            if ($data[$jenis] === []) {
                throw DapodikException::dibatalkan("Dapodik mengirim daftar {$label} kosong. Sync dibatalkan supaya data lama tidak ikut dinonaktifkan.");
            }
        }

        if ($paksa) {
            return;
        }

        foreach (['gtk' => [Gtk::class, 'ptk_id', 'GTK'], 'siswa' => [Siswa::class, 'peserta_didik_id', 'siswa']] as $jenis => [$model, $kunci, $label]) {
            $jumlahLama = $model::query()->where('aktif', true)->count();
            $jumlahBaru = count(array_unique(array_filter(array_column($data[$jenis], $kunci))));

            if ($jumlahLama > 0 && $jumlahBaru < $jumlahLama * (1 - self::BATAS_PENURUNAN)) {
                throw DapodikException::dibatalkan(
                    "Jumlah {$label} aktif turun dari {$jumlahLama} menjadi {$jumlahBaru} (lebih dari ".(self::BATAS_PENURUNAN * 100).'%). '
                    .'Sync dibatalkan. Bila memang benar, ulangi dengan opsi paksa.'
                );
            }
        }
    }

    /**
     * Tulis semua data. Dipanggil di dalam transaksi.
     *
     * @param  array{sekolah: array<string, mixed>, gtk: list<array<string, mixed>>, pengguna: list<array<string, mixed>>, rombel: list<array<string, mixed>>, siswa: list<array<string, mixed>>}  $data
     * @return array<string, array<string, int>>
     */
    private function simpan(array $data, string $semesterId): array
    {
        $this->simpanSekolah($data['sekolah']);
        $this->simpanSemester($semesterId);

        $rombelDisimpan = array_values(array_filter(
            $data['rombel'],
            fn (array $rombel): bool => in_array((string) ($rombel['jenis_rombel'] ?? ''), self::JENIS_ROMBEL_DISIMPAN, true)
                && (string) ($rombel['semester_id'] ?? '') === $semesterId,
        ));

        $ringkasan = [
            'jurusan' => $this->simpanJurusan($rombelDisimpan),
            'gtk' => $this->simpanGtk($data['gtk'], $data['pengguna']),
        ];

        $ringkasan['rombel'] = $this->simpanRombel($rombelDisimpan, $semesterId);
        $ringkasan['rombel']['dilewati'] = count($data['rombel']) - count($rombelDisimpan);
        $ringkasan['siswa'] = $this->simpanSiswa($data['siswa']);
        $ringkasan['anggota_rombel'] = $this->simpanAnggotaRombel($rombelDisimpan, $semesterId);

        return $ringkasan;
    }

    /**
     * @param  array<string, mixed>  $sekolah
     */
    private function simpanSekolah(array $sekolah): void
    {
        $nilai = ['sekolah_id' => $sekolah['sekolah_id']];

        foreach (['npsn', 'nss', 'nama', 'alamat_jalan', 'rt', 'rw', 'dusun', 'desa_kelurahan', 'kecamatan', 'kabupaten_kota', 'provinsi', 'kode_wilayah', 'kode_pos', 'nomor_telepon', 'nomor_fax', 'email', 'website', 'lintang', 'bujur'] as $kolom) {
            $nilai[$kolom] = $this->teks($sekolah[$kolom] ?? null);
        }

        $nilai['bentuk_pendidikan'] = $this->teks($sekolah['bentuk_pendidikan_id_str'] ?? null);
        $nilai['status_sekolah'] = $this->teks($sekolah['status_sekolah_str'] ?? null);
        $nilai['terakhir_sync_at'] = $this->waktuSync;

        Sekolah::upsert([$nilai], ['sekolah_id'], array_keys(array_diff_key($nilai, ['sekolah_id' => true])));
    }

    /**
     * Simpan semester, lalu jadikan aktif bila lebih baru dari semester aktif sekarang.
     */
    private function simpanSemester(string $semesterId): void
    {
        $tahun = (int) substr($semesterId, 0, 4);

        Semester::upsert([[
            'semester_id' => $semesterId,
            'tahun_ajaran' => $tahun.'/'.($tahun + 1),
            'semester' => (int) substr($semesterId, 4, 1),
        ]], ['semester_id'], ['tahun_ajaran', 'semester']);

        $semesterAktif = Semester::query()->where('aktif', true)->max('semester_id');

        if ($semesterAktif === null || strcmp($semesterId, (string) $semesterAktif) > 0) {
            Semester::query()->where('aktif', true)->update(['aktif' => false]);
            Semester::query()->whereKey($semesterId)->update(['aktif' => true]);
        }
    }

    /**
     * Jurusan diambil dari rombel kelas. Kolom kelompok tidak disentuh.
     *
     * @param  list<array<string, mixed>>  $rombel
     * @return array<string, int>
     */
    private function simpanJurusan(array $rombel): array
    {
        $baris = [];

        foreach ($rombel as $item) {
            $jurusanId = $this->teks($item['jurusan_id'] ?? null);

            if ($jurusanId === null || (string) $item['jenis_rombel'] !== Rombel::JENIS_KELAS) {
                continue;
            }

            $baris[$jurusanId] = [
                'jurusan_id' => $jurusanId,
                'nama' => $this->teks($item['jurusan_id_str'] ?? null) ?? $jurusanId,
            ];
        }

        $idLama = Jurusan::query()->pluck('jurusan_id')->all();

        foreach (array_chunk(array_values($baris), self::UKURAN_POTONGAN) as $potongan) {
            Jurusan::upsert($potongan, ['jurusan_id'], ['nama']);
        }

        return $this->ringkasanKosong([
            'total' => count($baris),
            'baru' => count(array_diff(array_keys($baris), $idLama)),
        ]);
    }

    /**
     * GTK dari getGtk, ditambah email dan nomor HP dari getPengguna.
     * Password dari getPengguna tidak pernah dibaca. Gelar lokal tidak disentuh.
     *
     * @param  list<array<string, mixed>>  $gtk
     * @param  list<array<string, mixed>>  $pengguna
     * @return array<string, int>
     */
    private function simpanGtk(array $gtk, array $pengguna): array
    {
        $email = [];
        $nomorHp = [];

        foreach ($pengguna as $akun) {
            $ptkId = $this->teks($akun['ptk_id'] ?? null);

            if ($ptkId === null) {
                continue;
            }

            $alamatEmail = $this->teks($akun['username'] ?? null);

            if ($alamatEmail !== null && filter_var($alamatEmail, FILTER_VALIDATE_EMAIL) !== false) {
                $email[$ptkId][strtolower($alamatEmail)] = strtolower($alamatEmail);
            }

            $nomorHp[$ptkId] ??= $this->teks($akun['no_hp'] ?? null);
        }

        $baris = [];

        foreach ($gtk as $item) {
            $ptkId = $this->teks($item['ptk_id'] ?? null);

            if ($ptkId === null) {
                continue;
            }

            $daftarEmail = array_values($email[$ptkId] ?? []);

            $baris[$ptkId] = [
                'ptk_id' => $ptkId,
                'ptk_terdaftar_id' => $this->teks($item['ptk_terdaftar_id'] ?? null),
                'nama' => $this->teks($item['nama'] ?? null) ?? '-',
                'nik' => $this->teks($item['nik'] ?? null),
                'nip' => $this->teks($item['nip'] ?? null),
                'nuptk' => $this->teks($item['nuptk'] ?? null),
                'jenis_kelamin' => $this->teks($item['jenis_kelamin'] ?? null),
                'tempat_lahir' => $this->teks($item['tempat_lahir'] ?? null),
                'tanggal_lahir' => $this->tanggal($item['tanggal_lahir'] ?? null),
                'agama' => $this->teks($item['agama_id_str'] ?? null),
                'jenis_ptk' => $this->teks($item['jenis_ptk_id_str'] ?? null),
                'jabatan_ptk' => $this->teks($item['jabatan_ptk_id_str'] ?? null),
                'status_kepegawaian' => $this->teks($item['status_kepegawaian_id_str'] ?? null),
                'pangkat_golongan' => $this->teks($item['pangkat_golongan_terakhir'] ?? null),
                'pendidikan_terakhir' => $this->teks($item['pendidikan_terakhir'] ?? null),
                'bidang_studi_terakhir' => $this->teks($item['bidang_studi_terakhir'] ?? null),
                'ptk_induk' => (string) ($item['ptk_induk'] ?? '') === '1',
                'tanggal_surat_tugas' => $this->tanggal($item['tanggal_surat_tugas'] ?? null),
                'email' => $daftarEmail[0] ?? null,
                'email_alternatif' => $daftarEmail[1] ?? null,
                'no_hp' => $nomorHp[$ptkId] ?? null,
                'aktif' => true,
                'terakhir_sync_at' => $this->waktuSync,
            ];
        }

        return $this->sinkronkan(Gtk::class, $baris);
    }

    /**
     * Rombel kelas dan ekskul untuk satu semester.
     *
     * @param  list<array<string, mixed>>  $rombel
     * @return array<string, int>
     */
    private function simpanRombel(array $rombel, string $semesterId): array
    {
        $ptkIdDikenal = array_flip(Gtk::query()->pluck('ptk_id')->all());
        $baris = [];

        foreach ($rombel as $item) {
            $rombelId = $this->teks($item['rombongan_belajar_id'] ?? null);

            if ($rombelId === null) {
                continue;
            }

            $isKelas = (string) $item['jenis_rombel'] === Rombel::JENIS_KELAS;
            $tingkat = (int) ($item['tingkat_pendidikan_id'] ?? 0);
            $ptkId = $this->teks($item['ptk_id'] ?? null);

            $baris[$rombelId] = [
                'rombongan_belajar_id' => $rombelId,
                'semester_id' => $semesterId,
                'nama' => $this->teks($item['nama'] ?? null) ?? '-',
                'jenis_rombel' => (string) $item['jenis_rombel'],
                'jenis_rombel_str' => $this->teks($item['jenis_rombel_str'] ?? null),
                'tingkat' => $tingkat > 0 ? $tingkat : null,
                'jurusan_id' => $isKelas ? $this->teks($item['jurusan_id'] ?? null) : null,
                'kurikulum' => $this->teks($item['kurikulum_id_str'] ?? null),
                'ruang' => $this->teks($item['id_ruang_str'] ?? null),
                'ptk_id' => $ptkId !== null && isset($ptkIdDikenal[$ptkId]) ? $ptkId : null,
                'nama_ekskul' => $isKelas ? null : ($this->teks($item['id_ekskul_str'] ?? null) ?? $this->teks($item['nm_ekskul'] ?? null)),
                'aktif' => true,
                'terakhir_sync_at' => $this->waktuSync,
            ];
        }

        return $this->sinkronkan(Rombel::class, $baris, fn (Builder $query) => $query->where('semester_id', $semesterId));
    }

    /**
     * @param  list<array<string, mixed>>  $siswa
     * @return array<string, int>
     */
    private function simpanSiswa(array $siswa): array
    {
        $baris = [];

        foreach ($siswa as $item) {
            $siswaId = $this->teks($item['peserta_didik_id'] ?? null);

            if ($siswaId === null) {
                continue;
            }

            $baris[$siswaId] = [
                'peserta_didik_id' => $siswaId,
                'registrasi_id' => $this->teks($item['registrasi_id'] ?? null),
                'nik' => $this->teks($item['nik'] ?? null),
                'nisn' => $this->teks($item['nisn'] ?? null),
                'nipd' => $this->teks($item['nipd'] ?? null),
                'nama' => $this->teks($item['nama'] ?? null) ?? '-',
                'jenis_kelamin' => $this->teks($item['jenis_kelamin'] ?? null),
                'tempat_lahir' => $this->teks($item['tempat_lahir'] ?? null),
                'tanggal_lahir' => $this->tanggal($item['tanggal_lahir'] ?? null),
                'agama' => $this->teks($item['agama_id_str'] ?? null),
                'tanggal_masuk_sekolah' => $this->tanggal($item['tanggal_masuk_sekolah'] ?? null),
                'jenis_pendaftaran' => $this->teks($item['jenis_pendaftaran_id_str'] ?? null),
                'sekolah_asal' => $this->teks($item['sekolah_asal'] ?? null),
                'alamat_jalan' => $this->teks($item['alamat_jalan'] ?? null),
                'nomor_telepon_rumah' => $this->teks($item['nomor_telepon_rumah'] ?? null),
                'nomor_telepon_seluler' => $this->teks($item['nomor_telepon_seluler'] ?? null),
                'email' => $this->teks($item['email'] ?? null),
                'nama_ayah' => $this->teks($item['nama_ayah'] ?? null),
                'pekerjaan_ayah' => $this->teks($item['pekerjaan_ayah_id_str'] ?? null),
                'nama_ibu' => $this->teks($item['nama_ibu'] ?? null),
                'pekerjaan_ibu' => $this->teks($item['pekerjaan_ibu_id_str'] ?? null),
                'nama_wali' => $this->teks($item['nama_wali'] ?? null),
                'pekerjaan_wali' => $this->teks($item['pekerjaan_wali_id_str'] ?? null),
                'anak_keberapa' => $this->angka($item['anak_keberapa'] ?? null),
                'tinggi_badan' => $this->angka($item['tinggi_badan'] ?? null),
                'berat_badan' => $this->angka($item['berat_badan'] ?? null),
                'kebutuhan_khusus' => $this->teks($item['kebutuhan_khusus'] ?? null),
                'aktif' => true,
                'terakhir_sync_at' => $this->waktuSync,
            ];
        }

        return $this->sinkronkan(Siswa::class, $baris);
    }

    /**
     * Anggota kelas dan ekskul dari getRombonganBelajar. Siswa yang tidak dikenal dilewati.
     * Anggota lama di semester ini yang sudah tidak ada di Dapodik dihapus.
     *
     * @param  list<array<string, mixed>>  $rombel
     * @return array<string, int>
     */
    private function simpanAnggotaRombel(array $rombel, string $semesterId): array
    {
        $siswaDikenal = array_flip(Siswa::query()->pluck('peserta_didik_id')->all());
        $baris = [];
        $pasangan = [];
        $dilewati = 0;

        foreach ($rombel as $item) {
            $rombelId = $this->teks($item['rombongan_belajar_id'] ?? null);

            foreach ((array) ($item['anggota_rombel'] ?? []) as $anggota) {
                $anggotaId = $this->teks($anggota['anggota_rombel_id'] ?? null);
                $siswaId = $this->teks($anggota['peserta_didik_id'] ?? null);

                if ($rombelId === null || $anggotaId === null || $siswaId === null || ! isset($siswaDikenal[$siswaId]) || isset($pasangan[$rombelId.'|'.$siswaId])) {
                    $dilewati++;

                    continue;
                }

                $pasangan[$rombelId.'|'.$siswaId] = true;
                $baris[$anggotaId] = [
                    'anggota_rombel_id' => $anggotaId,
                    'rombongan_belajar_id' => $rombelId,
                    'peserta_didik_id' => $siswaId,
                ];
            }
        }

        $idLama = AnggotaRombel::query()
            ->whereIn('rombongan_belajar_id', Rombel::query()->select('rombongan_belajar_id')->where('semester_id', $semesterId))
            ->pluck('anggota_rombel_id')
            ->all();

        $idDihapus = array_values(array_diff($idLama, array_keys($baris)));

        foreach (array_chunk($idDihapus, self::UKURAN_POTONGAN) as $potongan) {
            AnggotaRombel::query()->whereKey($potongan)->delete();
        }

        foreach (array_chunk(array_values($baris), self::UKURAN_POTONGAN) as $potongan) {
            AnggotaRombel::upsert($potongan, ['anggota_rombel_id'], ['rombongan_belajar_id', 'peserta_didik_id']);
        }

        return $this->ringkasanKosong([
            'total' => count($baris),
            'baru' => count(array_diff(array_keys($baris), $idLama)),
            'dihapus' => count($idDihapus),
            'dilewati' => $dilewati,
        ]);
    }

    /**
     * Upsert data yang punya kolom aktif, lalu nonaktifkan yang tidak dikirim Dapodik.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, array<string, mixed>>  $baris  Baris yang dikunci dengan primary key.
     * @param  (Closure(Builder<Model>): mixed)|null  $cakupan  Batas data yang boleh dinonaktifkan.
     * @return array<string, int>
     */
    private function sinkronkan(string $model, array $baris, ?Closure $cakupan = null): array
    {
        $kunci = (new $model)->getKeyName();
        $query = function () use ($model, $cakupan): Builder {
            $query = $model::query();
            $cakupan?->__invoke($query);

            return $query;
        };

        $statusLama = $query()->pluck('aktif', $kunci)->map(fn (mixed $aktif): bool => (bool) $aktif)->all();
        $idDinonaktifkan = array_keys(array_filter(
            array_diff_key($statusLama, $baris),
            fn (bool $aktif): bool => $aktif,
        ));

        if ($baris !== []) {
            $kolomDiperbarui = array_values(array_diff(array_keys(reset($baris)), [$kunci]));

            foreach (array_chunk(array_values($baris), self::UKURAN_POTONGAN) as $potongan) {
                $model::upsert($potongan, [$kunci], $kolomDiperbarui);
            }
        }

        foreach (array_chunk($idDinonaktifkan, self::UKURAN_POTONGAN) as $potongan) {
            $model::query()->whereKey($potongan)->update(['aktif' => false]);
        }

        return $this->ringkasanKosong([
            'total' => count($baris),
            'baru' => count(array_diff_key($baris, $statusLama)),
            'dinonaktifkan' => count($idDinonaktifkan),
            'aktif_kembali' => count(array_filter(
                array_intersect_key($statusLama, $baris),
                fn (bool $aktif): bool => ! $aktif,
            )),
        ]);
    }

    /**
     * @param  array<string, int>  $isi
     * @return array<string, int>
     */
    private function ringkasanKosong(array $isi): array
    {
        return [...['total' => 0, 'baru' => 0, 'dinonaktifkan' => 0, 'aktif_kembali' => 0, 'dihapus' => 0, 'dilewati' => 0], ...$isi];
    }

    /**
     * Rapikan teks: buang spasi di tepi, string kosong menjadi null.
     */
    private function teks(mixed $nilai): ?string
    {
        if ($nilai === null || is_array($nilai)) {
            return null;
        }

        $nilai = trim((string) $nilai);

        return $nilai === '' ? null : $nilai;
    }

    /**
     * Ambil tanggal berformat YYYY-MM-DD, selain itu null.
     */
    private function tanggal(mixed $nilai): ?string
    {
        $nilai = $this->teks($nilai);

        return $nilai !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', substr($nilai, 0, 10)) === 1
            ? substr($nilai, 0, 10)
            : null;
    }

    /**
     * Ambil bilangan bulat non-negatif, selain itu null.
     */
    private function angka(mixed $nilai): ?int
    {
        $nilai = $this->teks($nilai);

        return $nilai !== null && ctype_digit($nilai) ? (int) $nilai : null;
    }

    /**
     * Catat error tak terduga tanpa membocorkan isi data. Pesan QueryException
     * memuat nilai binding (bisa berisi NIK dan data pribadi), jadi tidak dicatat utuh.
     */
    private function laporkan(Throwable $exception): void
    {
        if ($exception instanceof QueryException) {
            Log::error('Sync Dapodik gagal saat menulis ke database.', [
                'kode' => $exception->getCode(),
                'driver' => $exception->errorInfo[2] ?? null,
            ]);

            return;
        }

        report($exception);
    }
}
