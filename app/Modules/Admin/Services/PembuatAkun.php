<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Admin\Exceptions\AkunTidakBisaDibuat;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Siswa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membuat akun login dari data Master (GTK dan siswa) beserta password acak.
 * Password hanya dikembalikan ke pemanggil untuk ditampilkan sekali, tidak pernah dicatat.
 * Role otomatis dari data Dapodik dipasang saat akun dibuat (hanya menambah, tidak pernah mencabut).
 */
class PembuatAkun
{
    /** Huruf dan angka tanpa karakter yang mirip (0/O, 1/l/I). */
    private const string HURUF_PASSWORD = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Gelar depan yang dibuang saat membuat username dari nama. */
    private const array GELAR_DEPAN = ['dr', 'drs', 'dra', 'ir', 'h', 'hj', 'prof'];

    public function buatPassword(int $panjang = 10): string
    {
        $batas = strlen(self::HURUF_PASSWORD) - 1;

        return collect(range(1, $panjang))
            ->map(fn (): string => self::HURUF_PASSWORD[random_int(0, $batas)])
            ->implode('');
    }

    /**
     * Nama menjadi username: tanpa gelar, huruf kecil, tanpa spasi dan tanda baca.
     * Contoh: "Dra. Mutia Atmaja, S.Pd." menjadi "mutiaatmaja".
     */
    public function normalisasiNama(string $nama): string
    {
        $kata = preg_split('/\s+/', trim(explode(',', $nama, 2)[0])) ?: [];

        while ($kata !== [] && in_array(Str::lower(str_replace('.', '', $kata[0])), self::GELAR_DEPAN, true)) {
            array_shift($kata);
        }

        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii(implode('', $kata)))) ?? '';
    }

    /**
     * Username GTK: NIP; bila tidak ada, nama yang dinormalisasi (ditambah angka bila bentrok).
     *
     * @param  list<string>  $sudahDipakai  username lain yang sudah "dipesan" (untuk pratinjau beberapa GTK sekaligus)
     */
    public function usernameUntukGtk(Gtk $gtk, array $sudahDipakai = []): string
    {
        $nip = preg_replace('/\D/', '', (string) $gtk->nip) ?? '';

        if ($nip !== '') {
            return $nip;
        }

        $dasar = $this->normalisasiNama((string) $gtk->nama) ?: 'gtk';
        $kandidat = $dasar;

        for ($urutan = 2; in_array($kandidat, $sudahDipakai, true) || User::query()->where('username', $kandidat)->exists(); $urutan++) {
            $kandidat = $dasar.$urutan;
        }

        return $kandidat;
    }

    /**
     * @return array{nama: string, username: string, password: string, peringatan: ?string, peran: list<string>}
     *
     * @throws AkunTidakBisaDibuat
     */
    public function buatUntukGtk(Gtk $gtk, ?string $email = null): array
    {
        if (! $gtk->aktif) {
            throw new AkunTidakBisaDibuat("{$gtk->nama} sudah tidak aktif di data Master.");
        }

        if (User::query()->where('ptk_id', $gtk->ptk_id)->exists()) {
            throw new AkunTidakBisaDibuat("{$gtk->nama} sudah punya akun.");
        }

        $pilihanEmail = array_filter([$gtk->email, $gtk->email_alternatif]);
        $email ??= $gtk->email;

        if ($email !== null && ! in_array($email, $pilihanEmail, true)) {
            throw new AkunTidakBisaDibuat("Email untuk {$gtk->nama} harus salah satu email dari Dapodik.");
        }

        return $this->simpan(
            ['name' => $gtk->nama_lengkap, 'username' => $this->usernameUntukGtk($gtk), 'ptk_id' => $gtk->ptk_id],
            $email,
            $this->peranUntukGtk($gtk),
        );
    }

    /**
     * @return array{nama: string, username: string, password: string, peringatan: ?string, peran: list<string>}
     *
     * @throws AkunTidakBisaDibuat
     */
    public function buatUntukSiswa(Siswa $siswa, ?string $email = null): array
    {
        if (! $siswa->aktif) {
            throw new AkunTidakBisaDibuat("{$siswa->nama} sudah tidak aktif di data Master.");
        }

        if (User::query()->where('peserta_didik_id', $siswa->peserta_didik_id)->exists()) {
            throw new AkunTidakBisaDibuat("{$siswa->nama} sudah punya akun.");
        }

        $nisn = preg_replace('/\D/', '', (string) $siswa->nisn) ?? '';

        if ($nisn === '') {
            throw new AkunTidakBisaDibuat("{$siswa->nama} belum punya NISN di Dapodik.");
        }

        if (User::query()->where('username', $nisn)->exists()) {
            throw new AkunTidakBisaDibuat("NISN {$nisn} sudah dipakai sebagai username akun lain.");
        }

        return $this->simpan(
            ['name' => $siswa->nama, 'username' => $nisn, 'peserta_didik_id' => $siswa->peserta_didik_id],
            filled($email) ? $email : $siswa->email,
            $this->peranUntukSiswa(),
        );
    }

    /**
     * Buat akun untuk semua GTK aktif yang belum punya akun, dalam satu transaksi.
     *
     * @return list<array{nama: string, username: string, password: string, peringatan: ?string, peran: list<string>}>
     */
    public function buatUntukSemuaGtk(): array
    {
        return DB::transaction(fn (): array => Gtk::query()
            ->yangAktif()
            ->whereNotIn('ptk_id', User::query()->select('ptk_id')->whereNotNull('ptk_id'))
            ->orderBy('nama')
            ->get()
            ->map(fn (Gtk $gtk): array => $this->buatUntukGtk($gtk))
            ->all());
    }

    /**
     * Buat akun untuk semua siswa aktif di satu rombel yang belum punya akun, dalam satu transaksi.
     *
     * @return list<array{nama: string, username: string, password: string, peringatan: ?string, peran: list<string>}>
     */
    public function buatUntukRombel(Rombel $rombel): array
    {
        return DB::transaction(fn (): array => $rombel->siswa()
            ->where('master_siswa.aktif', true)
            ->whereNotIn('master_siswa.peserta_didik_id', User::query()->select('peserta_didik_id')->whereNotNull('peserta_didik_id'))
            ->orderBy('master_siswa.nama')
            ->get()
            ->map(fn (Siswa $siswa): array => $this->buatUntukSiswa($siswa))
            ->all());
    }

    /**
     * Role otomatis untuk GTK berdasarkan jenis dan jabatan PTK di Dapodik.
     * Waka, kaprog, piket, operator, wali kelas, dan pembina ekskul diberikan manual.
     *
     * @return list<Peran>
     */
    public function peranUntukGtk(Gtk $gtk): array
    {
        $jenis = Str::lower(trim((string) $gtk->jenis_ptk));
        $jabatan = Str::lower((string) $gtk->jabatan_ptk);

        $peran = match ($jenis) {
            'guru' => [Peran::Guru],
            'kepala sekolah' => [Peran::KepalaSekolah, Peran::Guru],
            'tenaga kependidikan' => [Peran::TataUsaha],
            default => [],
        };

        if ($jenis === 'guru' && str_contains($jabatan, 'bimbingan konseling')) {
            $peran[] = Peran::Bk;
        }

        return $peran;
    }

    /**
     * @return list<Peran>
     */
    public function peranUntukSiswa(): array
    {
        return [Peran::Siswa];
    }

    /**
     * Pasang role otomatis ke akun yang sudah ada (dibuat sebelum aturan role otomatis).
     * Hanya menambah role yang belum dimiliki; akun yang data Master-nya nonaktif dilewati.
     * Aman dijalankan berkali-kali.
     *
     * @return array{diperiksa: int, ditambah: int, dilewati: int}
     */
    public function terapkanPeranOtomatis(): array
    {
        $hasil = ['diperiksa' => 0, 'ditambah' => 0, 'dilewati' => 0];

        User::query()
            ->tanpaSuperAdmin()
            ->where(fn ($query) => $query->whereNotNull('ptk_id')->orWhereNotNull('peserta_didik_id'))
            ->with(['roles', 'gtk', 'siswa'])
            ->chunkById(200, function ($daftar) use (&$hasil): void {
                DB::transaction(function () use ($daftar, &$hasil): void {
                    foreach ($daftar as $user) {
                        $hasil['diperiksa']++;

                        $peran = match (true) {
                            $user->ptk_id !== null && $user->gtk?->aktif => $this->peranUntukGtk($user->gtk),
                            $user->peserta_didik_id !== null && $user->siswa?->aktif => $this->peranUntukSiswa(),
                            default => null,
                        };

                        if ($peran === null) {
                            $hasil['dilewati']++;

                            continue;
                        }

                        $kurang = array_values(array_diff(
                            array_map(fn (Peran $item): string => $item->value, $peran),
                            $user->roles->pluck('name')->all(),
                        ));

                        if ($kurang !== []) {
                            $user->assignRole($kurang);
                            $hasil['ditambah']++;
                        }
                    }
                });
            });

        return $hasil;
    }

    /**
     * @param  array{name: string, username: string, ptk_id?: string, peserta_didik_id?: string}  $data
     * @param  list<Peran>  $peran
     * @return array{nama: string, username: string, password: string, peringatan: ?string, peran: list<string>}
     */
    private function simpan(array $data, ?string $email, array $peran): array
    {
        $email = filled($email) ? Str::lower(trim($email)) : null;
        $peringatan = null;

        if ($email !== null && User::query()->where('email', $email)->exists()) {
            $peringatan = "Email {$email} sudah dipakai akun lain, akun dibuat tanpa email.";
            $email = null;
        }

        $password = $this->buatPassword();

        DB::transaction(function () use ($data, $email, $password, $peran): void {
            $user = User::create([
                ...$data,
                'email' => $email,
                'password' => $password,
                'wajib_ganti_password' => true,
                'aktif' => true,
            ]);

            if ($peran !== []) {
                $user->assignRole(array_map(fn (Peran $item): string => $item->value, $peran));
            }
        });

        return [
            'nama' => $data['name'],
            'username' => $data['username'],
            'password' => $password,
            'peringatan' => $peringatan,
            'peran' => array_map(fn (Peran $item): string => $item->label(), $peran),
        ];
    }
}
