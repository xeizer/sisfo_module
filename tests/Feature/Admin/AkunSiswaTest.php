<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Models\AnggotaRombel;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AkunSiswaTest extends TestCase
{
    use RefreshDatabase;

    private const string KOMPONEN = 'admin::akun-siswa';

    private function rombelDenganSiswa(int $jumlah, array $atributRombel = []): Rombel
    {
        $semester = Semester::query()->where('aktif', true)->first() ?? Semester::factory()->aktif()->create();
        $rombel = Rombel::factory()->create(['semester_id' => $semester->semester_id, ...$atributRombel]);

        Siswa::factory()->count($jumlah)->create()->each(fn (Siswa $siswa) => AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $siswa->peserta_didik_id,
        ]));

        return $rombel;
    }

    private function masukSebagaiAdmin(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Peran::Admin->value));
    }

    public function test_hanya_rombel_kelas_semester_aktif_yang_bisa_dipilih(): void
    {
        $this->masukSebagaiAdmin();
        $this->rombelDenganSiswa(1, ['nama' => 'X RPL 1']);
        $this->rombelDenganSiswa(1, ['nama' => 'Ekskul Pramuka', 'jenis_rombel' => Rombel::JENIS_EKSKUL]);
        Rombel::factory()->create(['nama' => 'Kelas Semester Lalu']);

        Livewire::test(self::KOMPONEN)
            ->assertSee('X RPL 1')
            ->assertDontSee('Ekskul Pramuka')
            ->assertDontSee('Kelas Semester Lalu')
            ->assertSee('Pilih rombel terlebih dahulu');
    }

    public function test_buat_akun_satu_siswa_dengan_email_opsional_dan_validasi(): void
    {
        $this->masukSebagaiAdmin();
        $rombel = $this->rombelDenganSiswa(2);
        $siswa = $rombel->siswa()->first();

        Livewire::test(self::KOMPONEN)
            ->set('rombel', $rombel->rombongan_belajar_id)
            ->set("emailSiswa.{$siswa->peserta_didik_id}", 'bukan-email')
            ->call('buatAkun', $siswa->peserta_didik_id)
            ->assertHasErrors("emailSiswa.{$siswa->peserta_didik_id}")
            ->set("emailSiswa.{$siswa->peserta_didik_id}", 'siswa@contoh.test')
            ->call('buatAkun', $siswa->peserta_didik_id)
            ->assertHasNoErrors()
            ->assertSee('1 akun berhasil dibuat');

        $user = User::query()->where('peserta_didik_id', $siswa->peserta_didik_id)->sole();
        $this->assertSame($siswa->nisn, $user->username);
        $this->assertSame('siswa@contoh.test', $user->email);
    }

    public function test_buat_akun_satu_rombel_hanya_siswa_aktif_yang_belum_punya(): void
    {
        $this->masukSebagaiAdmin();
        $rombel = $this->rombelDenganSiswa(4);
        [$sudah, $nonaktif] = $rombel->siswa()->orderBy('master_siswa.nama')->take(2)->get()->all();
        User::factory()->siswa($sudah)->create();
        $nonaktif->update(['aktif' => false]);

        Livewire::test(self::KOMPONEN)
            ->set('rombel', $rombel->rombongan_belajar_id)
            ->call('buatSatuRombel')
            ->assertSet('hasil', fn (array $hasil): bool => count($hasil) === 2)
            ->assertSee('Cetak kartu akun');

        $this->assertSame(3, User::query()->whereNotNull('peserta_didik_id')->count());
        $this->assertFalse(User::query()->where('peserta_didik_id', $nonaktif->peserta_didik_id)->exists());
    }

    public function test_rombel_diakali_ditolak(): void
    {
        $this->masukSebagaiAdmin();
        $lama = Rombel::factory()->create();

        Livewire::test(self::KOMPONEN)
            ->set('rombel', $lama->rombongan_belajar_id)
            ->call('buatSatuRombel')
            ->assertNotFound();
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(self::KOMPONEN)->assertForbidden();
        $this->get('http://admin.sisfo.test/akun-siswa')->assertForbidden();
    }
}
