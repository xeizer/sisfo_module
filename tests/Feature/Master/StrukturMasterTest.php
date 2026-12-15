<?php

namespace Tests\Feature\Master;

use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StrukturMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_rombel_terhubung_ke_semester_jurusan_dan_wali(): void
    {
        $rombel = Rombel::factory()->create();

        $this->assertNotNull($rombel->semester);
        $this->assertNotNull($rombel->jurusan);
        $this->assertNotNull($rombel->wali);
        $this->assertTrue($rombel->wali->rombel->contains($rombel));
        $this->assertTrue($rombel->semester->rombel->contains($rombel));
    }

    public function test_siswa_dan_rombel_terhubung_lewat_anggota_rombel(): void
    {
        $kelas = Rombel::factory()->create();
        $ekskul = Rombel::factory()->ekskul()->create(['semester_id' => $kelas->semester_id]);
        $siswa = Siswa::factory()->create();

        foreach ([$kelas, $ekskul] as $rombel) {
            AnggotaRombel::create([
                'anggota_rombel_id' => fake()->uuid(),
                'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
                'peserta_didik_id' => $siswa->peserta_didik_id,
            ]);
        }

        $this->assertEqualsCanonicalizing(
            [$kelas->rombongan_belajar_id, $ekskul->rombongan_belajar_id],
            $siswa->rombel->pluck('rombongan_belajar_id')->all(),
        );
        $this->assertTrue($kelas->siswa->contains($siswa));
        $this->assertSame(1, $ekskul->anggotaRombel()->count());
    }

    /**
     * @return array<string, array{string, ?string, ?string, string}>
     */
    public static function kasusNamaLengkap(): array
    {
        return [
            'tanpa gelar lokal' => ['Budi Santoso', null, null, 'Budi Santoso'],
            'nama dapodik berkoma tanpa gelar lokal' => ['Budi Santoso, S.Pd', null, null, 'Budi Santoso, S.Pd'],
            'gelar depan dan belakang' => ['Budi Santoso', 'Drs.', 'M.Pd', 'Drs. Budi Santoso, M.Pd'],
            'hanya gelar belakang' => ['Budi Santoso', '', 'S.Kom', 'Budi Santoso, S.Kom'],
            'gelar dapodik dibuang bila gelar lokal diisi' => ['Budi Santoso, S.Pd', null, 'S.Pd., M.Pd', 'Budi Santoso, S.Pd., M.Pd'],
        ];
    }

    #[DataProvider('kasusNamaLengkap')]
    public function test_nama_lengkap_gtk_menggabungkan_gelar_lokal(string $nama, ?string $gelarDepan, ?string $gelarBelakang, string $hasil): void
    {
        $gtk = Gtk::factory()->make([
            'nama' => $nama,
            'gelar_depan' => $gelarDepan,
            'gelar_belakang' => $gelarBelakang,
        ]);

        $this->assertSame($hasil, $gtk->nama_lengkap);
    }

    public function test_scope_yang_aktif_hanya_mengambil_data_aktif(): void
    {
        Siswa::factory()->count(2)->create();
        Siswa::factory()->create(['aktif' => false]);
        Gtk::factory()->create(['aktif' => false]);

        $this->assertSame(2, Siswa::yangAktif()->count());
        $this->assertSame(0, Gtk::yangAktif()->count());
    }

    public function test_token_koneksi_dapodik_tidak_ikut_diserialisasi(): void
    {
        $koneksi = KoneksiDapodik::create([
            'alamat_ip' => '192.168.1.10',
            'port' => 5774,
            'npsn' => '12345678',
            'token' => 'token-rahasia-uji',
        ]);

        $this->assertArrayNotHasKey('token', $koneksi->toArray());
        $this->assertStringNotContainsString('token-rahasia-uji', $koneksi->toJson());
        $this->assertSame('token-rahasia-uji', $koneksi->fresh()->token);
    }

    public function test_port_koneksi_dapodik_bawaan_5774(): void
    {
        $koneksi = KoneksiDapodik::create([
            'alamat_ip' => '192.168.1.10',
            'npsn' => '12345678',
            'token' => 'token-rahasia-uji',
        ]);

        $this->assertSame(5774, $koneksi->fresh()->port);
    }
}
