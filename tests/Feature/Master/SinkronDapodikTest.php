<?php

namespace Tests\Feature\Master;

use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\LogSync;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SinkronDapodikTest extends TestCase
{
    use RefreshDatabase;

    private const string NPSN = '12345678';

    private const string TOKEN = 'token-rahasia-uji';

    private const string HASH_PASSWORD = '$2y$10$hashpasswordpalsudaridapodikyangtidakbolehtersimpan00';

    /**
     * Isi respons Dapodik palsu per endpoint.
     *
     * @var array<string, array<array-key, mixed>>
     */
    private array $dapodik = [];

    private bool $dapodikMati = false;

    protected function setUp(): void
    {
        parent::setUp();

        KoneksiDapodik::create([
            'alamat_ip' => '10.0.0.5',
            'port' => 5774,
            'npsn' => self::NPSN,
            'token' => self::TOKEN,
        ]);

        $this->dapodik = $this->dataDapodik(jumlahSiswa: 10);

        Http::fake(function (Request $request) {
            if ($this->dapodikMati) {
                return (Http::failedConnection())($request);
            }

            $endpoint = basename((string) parse_url($request->url(), PHP_URL_PATH));

            return Http::response(['results' => 1, 'id' => null, 'start' => 0, 'limit' => 20, 'rows' => $this->dapodik[$endpoint]]);
        });
    }

    public function test_sync_mengisi_semua_data_master(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])
            ->expectsOutputToContain('Sync selesai.')
            ->assertSuccessful();

        $this->assertSame(1, Sekolah::count());
        $this->assertSame(3, Gtk::count());
        $this->assertSame(10, Siswa::count());
        $this->assertSame(1, Jurusan::count());
        $this->assertSame(2, Rombel::count(), 'Rombel mapel pilihan tidak ikut disimpan.');
        $this->assertSame(11, AnggotaRombel::count(), '10 anggota kelas + 1 anggota ekskul yang dikenal.');

        $gtk = Gtk::find('ptk-1');
        $this->assertSame('guru1@contoh.sch.id', $gtk->email);
        $this->assertSame('guru1.lain@contoh.sch.id', $gtk->email_alternatif);
        $this->assertSame('081200000001', $gtk->no_hp);
        $this->assertNull(Gtk::find('ptk-2')->nip, 'String kosong dari Dapodik disimpan sebagai null.');

        $ekskul = Rombel::where('jenis_rombel', Rombel::JENIS_EKSKUL)->first();
        $this->assertNull($ekskul->tingkat);
        $this->assertNull($ekskul->jurusan_id);
        $this->assertSame('Palang Merah Remaja (PMR)', $ekskul->nama_ekskul);

        $semester = Semester::find('20261');
        $this->assertTrue($semester->aktif);
        $this->assertSame('2026/2027', $semester->tahun_ajaran);

        $log = LogSync::sole();
        $this->assertSame('berhasil', $log->status);
        $this->assertSame(1, $log->ringkasan['anggota_rombel']['dilewati'], 'Anggota ekskul yang siswanya tidak dikenal dilewati.');
    }

    public function test_password_dari_get_pengguna_tidak_tersimpan_di_tabel_mana_pun(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        foreach (DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false) as $tabel) {
            $isi = json_encode(DB::table($tabel)->get());
            $this->assertStringNotContainsString('hashpasswordpalsu', $isi, "Hash password ditemukan di tabel {$tabel}.");
        }
    }

    public function test_sync_ulang_tidak_menimpa_gelar_kode_guru_dan_kelompok_jurusan(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        Gtk::find('ptk-1')->update(['gelar_depan' => 'Drs.', 'gelar_belakang' => 'M.Pd', 'kode_guru' => 'A7']);
        Jurusan::query()->update(['kelompok' => 'AKL']);
        $this->dapodik['getGtk'][0]['nama'] = 'Nama Baru Dari Dapodik';

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $gtk = Gtk::find('ptk-1');
        $this->assertSame('Nama Baru Dari Dapodik', $gtk->nama);
        $this->assertSame('Drs.', $gtk->gelar_depan);
        $this->assertSame('M.Pd', $gtk->gelar_belakang);
        $this->assertSame('A7', $gtk->kode_guru);
        $this->assertSame('AKL', Jurusan::sole()->kelompok);
    }

    public function test_siswa_yang_hilang_dinonaktifkan_lalu_aktif_kembali(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $semula = $this->dapodik;
        array_pop($this->dapodik['getPesertaDidik']);
        array_pop($this->dapodik['getRombonganBelajar'][0]['anggota_rombel']);

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $this->assertFalse(Siswa::find('siswa-10')->aktif);
        $this->assertSame(9, Siswa::yangAktif()->count());
        $this->assertSame(10, Siswa::count(), 'Siswa tidak dihapus, hanya dinonaktifkan.');
        $this->assertFalse(AnggotaRombel::where('peserta_didik_id', 'siswa-10')->exists());

        $this->dapodik = $semula;
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $this->assertTrue(Siswa::find('siswa-10')->aktif);
        $this->assertSame(1, LogSync::latest('id')->first()->ringkasan['siswa']['aktif_kembali']);
    }

    public function test_respons_kosong_membatalkan_sync_dan_data_lama_utuh(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $this->dapodik['getPesertaDidik'] = [];

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261', '--paksa' => true])
            ->expectsOutputToContain('Sync dibatalkan')
            ->assertFailed();

        $this->assertSame(10, Siswa::yangAktif()->count());
        $this->assertSame('dibatalkan', LogSync::latest('id')->first()->status);
    }

    public function test_penurunan_drastis_dibatalkan_kecuali_dipaksa(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $this->dapodik['getPesertaDidik'] = array_slice($this->dapodik['getPesertaDidik'], 0, 6);

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])
            ->expectsOutputToContain('turun dari 10 menjadi 6')
            ->assertFailed();

        $this->assertSame(10, Siswa::yangAktif()->count());

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261', '--paksa' => true])->assertSuccessful();

        $this->assertSame(6, Siswa::yangAktif()->count());
    }

    public function test_dapodik_mati_menghasilkan_pesan_ramah_dan_data_lama_utuh(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $this->dapodikMati = true;

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])
            ->expectsOutputToContain('tidak bisa dihubungi')
            ->assertFailed();

        $this->assertSame(10, Siswa::yangAktif()->count());
        $this->assertSame('gagal', LogSync::latest('id')->first()->status);
    }

    public function test_npsn_berbeda_menggagalkan_sync(): void
    {
        $this->dapodik['getSekolah']['npsn'] = '87654321';

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])
            ->expectsOutputToContain('tidak sama dengan NPSN')
            ->assertFailed();

        $this->assertSame(0, Siswa::count());
        $this->assertSame('gagal', LogSync::sole()->status);
    }

    public function test_token_tidak_muncul_di_output_maupun_log(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])
            ->doesntExpectOutputToContain(self::TOKEN)
            ->assertSuccessful();

        $this->dapodikMati = true;

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])
            ->doesntExpectOutputToContain(self::TOKEN)
            ->assertFailed();

        $this->assertStringNotContainsString(self::TOKEN, LogSync::all()->toJson());

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && str_contains($request->url(), 'npsn='.self::NPSN)
            && str_contains($request->url(), 'semester_id=20261'));
    }

    public function test_semester_aktif_hanya_bergeser_ke_semester_yang_lebih_baru(): void
    {
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20261'])->assertSuccessful();

        $this->gantiSemester('20252');
        $this->artisan('master:sinkron-dapodik', ['--semester' => '20252'])->assertSuccessful();

        $this->assertSame('20261', Semester::where('aktif', true)->sole()->semester_id);

        $this->gantiSemester('20262');
        $this->artisan('master:sinkron-dapodik')->assertSuccessful();
        $this->assertSame('20261', Semester::where('aktif', true)->sole()->semester_id, 'Tanpa opsi, yang disinkron adalah semester aktif.');

        $this->artisan('master:sinkron-dapodik', ['--semester' => '20262'])->assertSuccessful();
        $this->assertSame('20262', Semester::where('aktif', true)->sole()->semester_id);
    }

    public function test_sync_tanpa_semester_dan_tanpa_semester_aktif_ditolak(): void
    {
        $this->artisan('master:sinkron-dapodik')
            ->expectsOutputToContain('Belum ada semester aktif')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_command_koneksi_menyimpan_pengaturan_tanpa_menampilkan_token(): void
    {
        KoneksiDapodik::query()->delete();

        $this->artisan('master:koneksi-dapodik')
            ->expectsQuestion('Alamat IP laptop Dapodik', '192.168.1.20')
            ->expectsQuestion('Port Web Service', '5774')
            ->expectsQuestion('NPSN sekolah', self::NPSN)
            ->expectsQuestion('Token Web Service', 'token-baru-uji')
            ->doesntExpectOutputToContain('token-baru-uji')
            ->assertSuccessful();

        $koneksi = KoneksiDapodik::sole();
        $this->assertSame('192.168.1.20', $koneksi->alamat_ip);
        $this->assertSame('token-baru-uji', $koneksi->token);
    }

    public function test_command_koneksi_menolak_input_tidak_valid(): void
    {
        $this->artisan('master:koneksi-dapodik')
            ->expectsQuestion('Alamat IP laptop Dapodik', 'bukan-ip')
            ->expectsQuestion('Port Web Service', '5774')
            ->expectsQuestion('NPSN sekolah', '123')
            ->expectsQuestion('Token Web Service (kosongkan bila tidak diganti)', '')
            ->assertFailed();

        $koneksi = KoneksiDapodik::sole();
        $this->assertSame('10.0.0.5', $koneksi->alamat_ip);
        $this->assertSame(self::TOKEN, $koneksi->token);
    }

    /**
     * Ganti semester pada semua respons palsu.
     */
    private function gantiSemester(string $semesterId): void
    {
        foreach ($this->dapodik['getRombonganBelajar'] as $indeks => $rombel) {
            $this->dapodik['getRombonganBelajar'][$indeks]['semester_id'] = $semesterId;
            $this->dapodik['getRombonganBelajar'][$indeks]['rombongan_belajar_id'] = $rombel['rombongan_belajar_id'].'-'.$semesterId;

            foreach ($rombel['anggota_rombel'] as $urutan => $anggota) {
                $this->dapodik['getRombonganBelajar'][$indeks]['anggota_rombel'][$urutan]['anggota_rombel_id'] = $anggota['anggota_rombel_id'].'-'.$semesterId;
            }
        }
    }

    /**
     * Respons Dapodik palsu dengan bentuk yang sama seperti respons asli.
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function dataDapodik(int $jumlahSiswa): array
    {
        $gtk = [];

        foreach ([1, 2, 3] as $nomor) {
            $gtk[] = [
                'ptk_id' => "ptk-{$nomor}",
                'ptk_terdaftar_id' => "terdaftar-{$nomor}",
                'nama' => "Guru {$nomor}",
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Pontianak',
                'tanggal_lahir' => '1980-01-0'.$nomor,
                'agama_id_str' => 'Islam',
                'nik' => '610000000000000'.$nomor,
                'nip' => $nomor === 2 ? '' : '19800101200001100'.$nomor,
                'nuptk' => '000000000000000'.$nomor,
                'jenis_ptk_id_str' => 'Guru Mapel',
                'jabatan_ptk_id_str' => 'Guru',
                'status_kepegawaian_id_str' => 'PNS',
                'pangkat_golongan_terakhir' => 'III/a',
                'ptk_induk' => '1',
                'tanggal_surat_tugas' => '2020-07-01',
                'rwy_pend_formal' => [],
                'rwy_kepangkatan' => [],
            ];
        }

        $pengguna = [
            ['username' => 'guru1@contoh.sch.id', 'ptk_id' => 'ptk-1', 'no_hp' => '081200000001', 'password' => self::HASH_PASSWORD],
            ['username' => 'guru1.lain@contoh.sch.id', 'ptk_id' => 'ptk-1', 'no_hp' => null, 'password' => self::HASH_PASSWORD],
            ['username' => 'guru2@contoh.sch.id', 'ptk_id' => 'ptk-2', 'no_hp' => '', 'password' => self::HASH_PASSWORD],
            ['username' => 'operator@contoh.sch.id', 'ptk_id' => null, 'no_hp' => null, 'password' => self::HASH_PASSWORD],
        ];

        $siswa = [];
        $anggotaKelas = [];

        for ($nomor = 1; $nomor <= $jumlahSiswa; $nomor++) {
            $siswa[] = [
                'peserta_didik_id' => "siswa-{$nomor}",
                'registrasi_id' => "registrasi-{$nomor}",
                'nik' => '6100000000001'.str_pad((string) $nomor, 3, '0', STR_PAD_LEFT),
                'nisn' => '00000000'.str_pad((string) $nomor, 2, '0', STR_PAD_LEFT),
                'nipd' => (string) (1000 + $nomor),
                'nama' => "Siswa {$nomor}",
                'jenis_kelamin' => 'P',
                'tempat_lahir' => 'Pontianak',
                'tanggal_lahir' => '2010-05-05',
                'agama_id_str' => 'Islam',
                'tanggal_masuk_sekolah' => '2025-07-14',
                'jenis_pendaftaran_id_str' => 'Siswa baru',
                'alamat_jalan' => 'Jl. Contoh',
                'email' => null,
                'nama_ibu' => "Ibu {$nomor}",
                'pekerjaan_ibu_id_str' => 'Tidak bekerja',
                'anak_keberapa' => '1',
                'tinggi_badan' => '160',
                'berat_badan' => '',
                'kebutuhan_khusus' => 'Tidak ada',
                'semester_id' => '20261',
                'rombongan_belajar_id' => 'rombel-kelas',
                'anggota_rombel_id' => "anggota-{$nomor}",
            ];
            $anggotaKelas[] = ['anggota_rombel_id' => "anggota-{$nomor}", 'peserta_didik_id' => "siswa-{$nomor}"];
        }

        $rombel = [
            [
                'rombongan_belajar_id' => 'rombel-kelas',
                'nama' => 'X AKL 1',
                'tingkat_pendidikan_id' => '10',
                'semester_id' => '20261',
                'jenis_rombel' => '1',
                'jenis_rombel_str' => 'Kelas',
                'kurikulum_id_str' => 'Kurikulum Merdeka',
                'id_ruang_str' => 'Ruang 1',
                'ptk_id' => 'ptk-1',
                'jurusan_id' => '35014',
                'jurusan_id_str' => 'Akuntansi dan Keuangan Lembaga',
                'anggota_rombel' => $anggotaKelas,
                'pembelajaran' => [],
            ],
            [
                'rombongan_belajar_id' => 'rombel-mapel-pilihan',
                'nama' => 'X AKL 1',
                'tingkat_pendidikan_id' => '10',
                'semester_id' => '20261',
                'jenis_rombel' => '16',
                'jenis_rombel_str' => 'Matapelajaran Pilihan',
                'ptk_id' => 'ptk-2',
                'jurusan_id' => '35014',
                'jurusan_id_str' => 'Akuntansi dan Keuangan Lembaga',
                'anggota_rombel' => $anggotaKelas,
                'pembelajaran' => [],
            ],
            [
                'rombongan_belajar_id' => 'rombel-ekskul',
                'nama' => 'PMR',
                'tingkat_pendidikan_id' => '0',
                'semester_id' => '20261',
                'jenis_rombel' => '51',
                'jenis_rombel_str' => 'Ekstrakurikuler',
                'ptk_id' => 'ptk-3',
                'jurusan_id' => '35014605',
                'jurusan_id_str' => 'Akuntansi',
                'nm_ekskul' => 'PMR',
                'id_ekskul_str' => 'Palang Merah Remaja (PMR)',
                'anggota_rombel' => [
                    ['anggota_rombel_id' => 'anggota-ekskul-1', 'peserta_didik_id' => 'siswa-1'],
                    ['anggota_rombel_id' => 'anggota-ekskul-x', 'peserta_didik_id' => 'siswa-tidak-dikenal'],
                ],
                'pembelajaran' => [],
            ],
        ];

        return [
            'getSekolah' => [
                'sekolah_id' => 'sekolah-1',
                'nama' => 'SMKN Contoh',
                'npsn' => self::NPSN,
                'bentuk_pendidikan_id_str' => 'SMK',
                'status_sekolah_str' => 'Negeri',
                'alamat_jalan' => 'Jl. Sekolah',
                'nomor_fax' => null,
            ],
            'getGtk' => $gtk,
            'getPengguna' => $pengguna,
            'getRombonganBelajar' => $rombel,
            'getPesertaDidik' => $siswa,
        ];
    }
}
