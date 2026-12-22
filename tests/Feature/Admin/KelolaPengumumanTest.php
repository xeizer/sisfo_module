<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Admin\Models\Pengumuman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KelolaPengumumanTest extends TestCase
{
    use RefreshDatabase;

    private const string DAFTAR = 'admin::informasi.pengumuman';

    private const string FORM = 'admin::informasi.pengumuman-form';

    private function pengelola(Peran $peran = Peran::Admin): User
    {
        return User::factory()->create()->assignRole($peran->value);
    }

    private function formatInput(\DateTimeInterface $waktu): string
    {
        return $waktu->format('Y-m-d\TH:i');
    }

    public function test_hak_akses_halaman_pengumuman(): void
    {
        Role::findOrCreate('hanya-admin', 'web')->givePermissionTo(IzinAdmin::AksesAdmin->value);
        $hanyaAksesAdmin = User::factory()->create()->assignRole('hanya-admin');
        $pengumuman = Pengumuman::factory()->create();

        foreach ([route('admin.pengumuman'), route('admin.pengumuman.tulis'), route('admin.pengumuman.ubah', $pengumuman)] as $url) {
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
            $this->actingAs($hanyaAksesAdmin)->get($url)->assertForbidden();
            $this->actingAs($this->pengelola())->get($url)->assertOk();
            $this->actingAs($this->pengelola(Peran::TataUsaha))->get($url)->assertOk();
            $this->actingAs($this->pengelola(Peran::WakaHumas))->get($url)->assertOk();
        }

        Livewire::actingAs($hanyaAksesAdmin)->test(self::FORM)->assertForbidden();
        Livewire::actingAs($hanyaAksesAdmin)->test(self::DAFTAR)->assertForbidden();
        $this->assertModelExists($pengumuman);
    }

    public function test_izin_lewat_hak_akses_cukup_untuk_mengelola(): void
    {
        Role::findOrCreate('humas-tamu', 'web')->givePermissionTo([IzinAdmin::AksesAdmin->value, IzinAdmin::KelolaPengumuman->value]);
        $pengguna = User::factory()->create()->assignRole('humas-tamu');

        $this->actingAs($pengguna)->get(route('admin.pengumuman'))->assertOk();
        $this->actingAs($pengguna)->get(route('admin.berita'))->assertForbidden();
    }

    public function test_terbitkan_pengumuman_penting_dengan_lampiran_dan_tanggal_berakhir(): void
    {
        Storage::fake('public');
        $zona = config('sisfo.zona_waktu');

        Livewire::actingAs($this->pengelola(Peran::TataUsaha))
            ->test(self::FORM)
            ->set('judul', 'Pendaftaran SPMB 2027')
            ->set('isi', 'Persyaratan ada di lampiran.')
            ->set('penting', true)
            ->set('berakhirPada', $this->formatInput(now($zona)->addMonth()))
            ->set('lampiran', UploadedFile::fake()->create('jadwal.pdf', 300, 'application/pdf'))
            ->call('terbitkan')
            ->assertHasNoErrors()
            ->assertRedirect();

        $pengumuman = Pengumuman::query()->sole();
        $this->assertTrue($pengumuman->penting);
        $this->assertSame(Pengumuman::TERBIT, $pengumuman->status());
        $this->assertNotNull($pengumuman->berakhir_pada);
        $this->assertStringStartsWith('pengumuman/', $pengumuman->lampiran);
        $this->assertSame('PDF', $pengumuman->jenisLampiran());
        Storage::disk('public')->assertExists($pengumuman->lampiran);
    }

    public function test_validasi_lampiran_dan_tanggal(): void
    {
        Storage::fake('public');
        $zona = config('sisfo.zona_waktu');

        $komponen = Livewire::actingAs($this->pengelola())->test(self::FORM)
            ->set('judul', 'Judul')->set('isi', 'Isi');

        $komponen->set('lampiran', UploadedFile::fake()->create('berbahaya.svg', 10, 'image/svg+xml'))->call('simpanDraf')
            ->assertHasErrors(['lampiran']);
        $komponen->set('lampiran', UploadedFile::fake()->create('makro.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))->call('simpanDraf')
            ->assertHasErrors(['lampiran']);
        $komponen->set('lampiran', UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf'))->call('simpanDraf')
            ->assertHasErrors(['lampiran']);

        $komponen->set('lampiran', null)
            ->set('terbitPada', $this->formatInput(now($zona)->addDays(5)))
            ->set('berakhirPada', $this->formatInput(now($zona)->addDays(2)))
            ->call('terbitkan')
            ->assertHasErrors(['berakhirPada']);

        $this->assertSame(0, Pengumuman::query()->count());
    }

    public function test_tanggal_berakhir_yang_sudah_lewat_memberi_peringatan(): void
    {
        $pengumuman = Pengumuman::factory()->create();
        $zona = config('sisfo.zona_waktu');

        Livewire::actingAs($this->pengelola())->test(self::FORM, ['pengumuman' => $pengumuman])
            ->set('berakhirPada', $this->formatInput(now($zona)->subHour()))
            ->call('terbitkan')
            ->assertHasNoErrors()
            ->assertDispatched('toast', jenis: 'peringatan');

        $this->assertSame(Pengumuman::BERAKHIR, $pengumuman->refresh()->status());
    }

    public function test_hapus_pengumuman_menghapus_lampiran(): void
    {
        Storage::fake('public');
        $jalur = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')->store('pengumuman', 'public');
        $pengumuman = Pengumuman::factory()->create(['judul' => 'Libur Semester', 'lampiran' => $jalur]);

        Livewire::actingAs($this->pengelola())->test(self::DAFTAR)
            ->call('hapus', $pengumuman->id)
            ->assertDispatched('toast', pesan: 'Pengumuman "Libur Semester" dihapus.');

        $this->assertModelMissing($pengumuman);
        Storage::disk('public')->assertMissing($jalur);
    }

    public function test_daftar_menyaring_status_berlaku_dan_berakhir(): void
    {
        Pengumuman::factory()->create(['judul' => 'Masih Berlaku']);
        Pengumuman::factory()->berakhir()->create(['judul' => 'Sudah Lewat']);
        Pengumuman::factory()->draf()->create(['judul' => 'Belum Terbit']);

        Livewire::actingAs($this->pengelola())->test(self::DAFTAR)
            ->set('status', Pengumuman::TERBIT)->assertSee('Masih Berlaku')->assertDontSee('Sudah Lewat')->assertDontSee('Belum Terbit')
            ->set('status', Pengumuman::BERAKHIR)->assertSee('Sudah Lewat')->assertDontSee('Masih Berlaku')
            ->set('status', Pengumuman::DRAF)->assertSee('Belum Terbit')->assertDontSee('Sudah Lewat');
    }
}
