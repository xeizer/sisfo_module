<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Admin\Exceptions\AkunTidakBisaDibuat;
use App\Modules\Admin\Services\PembuatAkun;
use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PembuatAkunTest extends TestCase
{
    use RefreshDatabase;

    private function pembuat(): PembuatAkun
    {
        return app(PembuatAkun::class);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function contohNama(): array
    {
        return [
            'gelar belakang' => ['Mutia Atmaja, S.Pd.', 'mutiaatmaja'],
            'gelar depan dan belakang' => ['Dra. Hj. Siti Aminah, M.Pd', 'sitiaminah'],
            'gelar Dr tanpa titik' => ['Dr Budi Santoso', 'budisantoso'],
            'tanda baca dan huruf aksen' => ["Muh. Rizky O'Neil Ândre", 'muhrizkyoneilandre'],
            'spasi berlebih' => ['  Ani   Lestari  ', 'anilestari'],
        ];
    }

    #[DataProvider('contohNama')]
    public function test_normalisasi_nama_untuk_username(string $nama, string $harapan): void
    {
        $this->assertSame($harapan, $this->pembuat()->normalisasiNama($nama));
    }

    public function test_username_gtk_memakai_nip(): void
    {
        $gtk = Gtk::factory()->create(['nip' => '19800101 200501 1 001']);

        $this->assertSame('198001012005011001', $this->pembuat()->usernameUntukGtk($gtk));
    }

    public function test_username_gtk_tanpa_nip_ditambah_angka_bila_bentrok(): void
    {
        User::factory()->create(['username' => 'mutiaatmaja']);
        $gtk = Gtk::factory()->create(['nip' => null, 'nama' => 'Mutia Atmaja, S.Pd.']);

        $this->assertSame('mutiaatmaja2', $this->pembuat()->usernameUntukGtk($gtk));
        $this->assertSame('mutiaatmaja3', $this->pembuat()->usernameUntukGtk($gtk, ['mutiaatmaja2']));
    }

    public function test_akun_gtk_dibuat_dengan_email_huruf_kecil_dan_wajib_ganti_password(): void
    {
        $gtk = Gtk::factory()->create(['nama' => 'Budi, S.Kom', 'gelar_depan' => null, 'gelar_belakang' => null, 'email' => 'Budi.Guru@Contoh.Test']);

        $hasil = $this->pembuat()->buatUntukGtk($gtk);

        $user = User::query()->where('ptk_id', $gtk->ptk_id)->sole();
        $this->assertSame('Budi, S.Kom', $user->name);
        $this->assertSame('budi.guru@contoh.test', $user->email);
        $this->assertSame($gtk->nip, $user->username);
        $this->assertTrue($user->wajib_ganti_password);
        $this->assertTrue(Hash::check($hasil['password'], $user->password));
        $this->assertMatchesRegularExpression('/^[a-km-np-zA-HJ-NP-Z2-9]{10}$/', $hasil['password']);
        $this->assertNull($hasil['peringatan']);
    }

    public function test_gtk_dengan_dua_email_bisa_memilih_email_alternatif_tapi_tidak_email_lain(): void
    {
        $gtk = Gtk::factory()->create(['email' => 'utama@contoh.test', 'email_alternatif' => 'kedua@contoh.test']);

        $this->pembuat()->buatUntukGtk($gtk, 'kedua@contoh.test');
        $this->assertSame('kedua@contoh.test', User::query()->where('ptk_id', $gtk->ptk_id)->value('email'));

        $lain = Gtk::factory()->create(['email' => 'a@contoh.test']);
        $this->expectException(AkunTidakBisaDibuat::class);
        $this->pembuat()->buatUntukGtk($lain, 'bukan-miliknya@contoh.test');
    }

    public function test_email_yang_sudah_dipakai_akun_lain_tidak_disalin(): void
    {
        User::factory()->superAdmin()->create(['email' => 'operator@contoh.test']);
        $gtk = Gtk::factory()->create(['email' => 'operator@contoh.test']);

        $hasil = $this->pembuat()->buatUntukGtk($gtk);

        $this->assertNull(User::query()->where('ptk_id', $gtk->ptk_id)->value('email'));
        $this->assertStringContainsString('sudah dipakai akun lain', $hasil['peringatan']);
    }

    public function test_tidak_bisa_membuat_akun_ganda_atau_untuk_data_nonaktif(): void
    {
        $gtk = Gtk::factory()->create();
        $this->pembuat()->buatUntukGtk($gtk);

        try {
            $this->pembuat()->buatUntukGtk($gtk);
            $this->fail('Akun ganda seharusnya ditolak.');
        } catch (AkunTidakBisaDibuat $e) {
            $this->assertStringContainsString('sudah punya akun', $e->getMessage());
        }

        $this->expectException(AkunTidakBisaDibuat::class);
        $this->pembuat()->buatUntukSiswa(Siswa::factory()->create(['aktif' => false]));
    }

    public function test_akun_siswa_memakai_nisn_dan_email_opsional(): void
    {
        $tanpaEmail = Siswa::factory()->create(['nisn' => '0012345678', 'email' => null]);
        $denganEmail = Siswa::factory()->create(['email' => 'dapodik@contoh.test']);

        $this->pembuat()->buatUntukSiswa($tanpaEmail);
        $this->pembuat()->buatUntukSiswa($denganEmail, 'Pilihan@Contoh.Test');

        $this->assertSame('0012345678', User::query()->where('peserta_didik_id', $tanpaEmail->peserta_didik_id)->value('username'));
        $this->assertNull(User::query()->where('peserta_didik_id', $tanpaEmail->peserta_didik_id)->value('email'));
        $this->assertSame('pilihan@contoh.test', User::query()->where('peserta_didik_id', $denganEmail->peserta_didik_id)->value('email'));
    }

    public function test_akun_baru_bisa_login_dengan_nip_nisn_dan_email(): void
    {
        $gtk = Gtk::factory()->create(['email' => 'guru@contoh.test']);
        $siswa = Siswa::factory()->create();
        $akunGtk = $this->pembuat()->buatUntukGtk($gtk);
        $akunSiswa = $this->pembuat()->buatUntukSiswa($siswa);

        foreach ([[$gtk->nip, $akunGtk['password']], ['GURU@contoh.test', $akunGtk['password']], [$siswa->nisn, $akunSiswa['password']]] as [$identitas, $password]) {
            Livewire::test('saya::login')
                ->set('identitas', $identitas)
                ->set('password', $password)
                ->call('masuk')
                ->assertHasNoErrors();

            $this->assertAuthenticated();
            auth()->logout();
        }
    }

    /**
     * @return array<string, array{array<string, string>, list<Peran>}>
     */
    public static function contohPeranGtk(): array
    {
        return [
            'guru mapel' => [['jenis_ptk' => 'Guru', 'jabatan_ptk' => 'Guru Matematika'], [Peran::Guru]],
            'guru BK' => [['jenis_ptk' => 'Guru', 'jabatan_ptk' => 'Guru Bimbingan Konseling'], [Peran::Guru, Peran::Bk]],
            'kepala sekolah' => [['jenis_ptk' => 'Kepala Sekolah', 'jabatan_ptk' => 'Kepala Sekolah'], [Peran::KepalaSekolah, Peran::Guru]],
            'tenaga kependidikan' => [['jenis_ptk' => 'Tenaga Kependidikan', 'jabatan_ptk' => 'Tenaga Administrasi Sekolah'], [Peran::TataUsaha]],
            'jenis tidak dikenal' => [['jenis_ptk' => 'Laboran', 'jabatan_ptk' => 'Laboran'], []],
        ];
    }

    /**
     * @param  array<string, string>  $atribut
     * @param  list<Peran>  $harapan
     */
    #[DataProvider('contohPeranGtk')]
    public function test_akun_gtk_mendapat_role_otomatis_sesuai_jenis_dan_jabatan(array $atribut, array $harapan): void
    {
        $gtk = Gtk::factory()->create($atribut);

        $hasil = $this->pembuat()->buatUntukGtk($gtk);

        $user = User::query()->where('ptk_id', $gtk->ptk_id)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            array_map(fn (Peran $peran): string => $peran->value, $harapan),
            $user->getRoleNames()->all(),
        );
        $this->assertEqualsCanonicalizing(array_map(fn (Peran $peran): string => $peran->label(), $harapan), $hasil['peran']);
    }

    public function test_akun_siswa_dan_pembuatan_massal_mendapat_role_otomatis(): void
    {
        $guru = Gtk::factory()->count(2)->create(['jenis_ptk' => 'Guru', 'jabatan_ptk' => 'Guru TIK']);
        $rombel = Rombel::factory()->create();
        Siswa::factory()->count(2)->create()->each(fn (Siswa $siswa) => AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $siswa->peserta_didik_id,
        ]));

        $this->pembuat()->buatUntukSemuaGtk();
        $hasilSiswa = $this->pembuat()->buatUntukRombel($rombel);

        $this->assertSame(2, User::query()->whereIn('ptk_id', $guru->pluck('ptk_id'))->role(Peran::Guru->value)->count());
        $this->assertSame(2, User::query()->role(Peran::Siswa->value)->count());
        $this->assertSame(['Siswa'], $hasilSiswa[0]['peran']);
    }

    public function test_terapkan_role_otomatis_ke_akun_lama_hanya_menambah_dan_aman_diulang(): void
    {
        $guruBk = Gtk::factory()->create(['jenis_ptk' => 'Guru', 'jabatan_ptk' => 'Guru Bimbingan Konseling']);
        $siswa = Siswa::factory()->create();
        $alumni = Siswa::factory()->create(['aktif' => false]);

        $akunGuru = User::factory()->gtk($guruBk)->create()->assignRole(Peran::WakaKesiswaan->value);
        $akunSiswa = User::factory()->siswa($siswa)->create();
        $akunAlumni = User::factory()->siswa($alumni)->create();
        User::factory()->create();

        $hasil = $this->pembuat()->terapkanPeranOtomatis();

        $this->assertSame(['diperiksa' => 3, 'ditambah' => 2, 'dilewati' => 1], $hasil);
        $this->assertEqualsCanonicalizing(['guru', 'bk', 'waka-kesiswaan'], $akunGuru->fresh()->getRoleNames()->all());
        $this->assertSame(['siswa'], $akunSiswa->fresh()->getRoleNames()->all());
        $this->assertSame([], $akunAlumni->fresh()->getRoleNames()->all());

        $this->assertSame(['diperiksa' => 3, 'ditambah' => 0, 'dilewati' => 1], $this->pembuat()->terapkanPeranOtomatis());
    }
}
