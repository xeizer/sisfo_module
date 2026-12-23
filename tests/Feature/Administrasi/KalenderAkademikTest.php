<?php

namespace Tests\Feature\Administrasi;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Enums\JenisAgenda;
use App\Modules\Administrasi\Models\Kalender;
use App\Modules\Administrasi\Services\HariEfektif;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KalenderAkademikTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'administrasi::kalender';

    private function tanggalEfektif(string $bulan): array
    {
        return array_map(
            fn (CarbonImmutable $t): string => $t->format('j'),
            app(HariEfektif::class)->dalamBulan(CarbonImmutable::parse($bulan.'-01', config('sisfo.zona_waktu'))),
        );
    }

    public function test_hari_efektif_senin_sampai_jumat_dikurangi_libur(): void
    {
        $this->assertCount(21, $this->tanggalEfektif('2027-01'), 'Januari 2027 punya 21 hari Senin–Jumat.');

        Kalender::factory()->libur('2027-01-01')->create(['judul' => 'Tahun Baru']);
        Kalender::factory()->libur('2027-01-05')->create(['judul' => "Isra Mi'raj"]);
        Kalender::factory()->libur('2027-01-09', '2027-01-10')->create(['judul' => 'Libur akhir pekan']);
        Kalender::factory()->ujian()->create(['mulai' => '2027-01-25', 'selesai' => '2027-01-27']);
        Kalender::factory()->kegiatan()->create(['mulai' => '2027-01-15', 'selesai' => '2027-01-15']);

        $efektif = $this->tanggalEfektif('2027-01');
        $this->assertCount(19, $efektif);
        $this->assertNotContains('1', $efektif);
        $this->assertNotContains('5', $efektif);
        $this->assertContains('25', $efektif, 'Ujian tidak mengurangi hari efektif.');
        $this->assertContains('15', $efektif, 'Kegiatan tidak mengurangi hari efektif.');
        $this->assertSame(['2027-01-01' => 'Tahun Baru', '2027-01-05' => "Isra Mi'raj"], app(HariEfektif::class)->tanggalLibur(CarbonImmutable::parse('2027-01-01')));
    }

    public function test_libur_melintasi_pergantian_bulan_dihitung_di_kedua_bulan(): void
    {
        Kalender::factory()->libur('2026-12-21', '2027-01-08')->create(['judul' => 'Libur semester']);

        $this->assertSame(['1', '2', '3', '4', '7', '8', '9', '10', '11', '14', '15', '16', '17', '18'], $this->tanggalEfektif('2026-12'));
        $this->assertSame('11', $this->tanggalEfektif('2027-01')[0]);
    }

    public function test_libur_melewati_akhir_bulan_tidak_melewatkan_tanggal_terakhir(): void
    {
        Kalender::factory()->libur('2027-03-30', '2027-04-02')->create();

        $maret = $this->tanggalEfektif('2027-03');
        $this->assertNotContains('30', $maret);
        $this->assertNotContains('31', $maret, 'Tanggal terakhir bulan ikut libur.');
        $this->assertSame('5', $this->tanggalEfektif('2027-04')[0]);
    }

    public function test_agenda_tampil_di_sel_tanggalnya_termasuk_rentang_beberapa_hari(): void
    {
        Kalender::factory()->libur('2027-01-01')->create(['judul' => 'Tahun Baru']);
        Kalender::factory()->ujian()->create(['judul' => 'Asesmen', 'mulai' => '2027-01-25', 'selesai' => '2027-01-27']);

        $komponen = Livewire::actingAs(User::factory()->create()->assignRole(Peran::TataUsaha->value))
            ->test(self::HALAMAN, ['bulan' => '2027-01']);

        $judulPerTanggal = collect($komponen->instance()->sel())
            ->filter(fn (array $sel): bool => $sel['agenda']->isNotEmpty())
            ->mapWithKeys(fn (array $sel): array => [$sel['tanggal']->toDateString() => $sel['agenda']->pluck('judul')->all()])
            ->all();

        $this->assertSame([
            '2027-01-01' => ['Tahun Baru'],
            '2027-01-25' => ['Asesmen'],
            '2027-01-26' => ['Asesmen'],
            '2027-01-27' => ['Asesmen'],
        ], $judulPerTanggal);
    }

    public function test_waka_kurikulum_bisa_menambah_mengubah_dan_menghapus_agenda(): void
    {
        $waka = User::factory()->create()->assignRole(Peran::WakaKurikulum->value);

        $komponen = Livewire::actingAs($waka)
            ->test(self::HALAMAN, ['bulan' => '2027-01'])
            ->call('bukaTambah', '2027-01-05')
            ->set('judul', "Isra Mi'raj")
            ->set('jenis', JenisAgenda::Libur->value)
            ->call('simpan')
            ->assertHasNoErrors()
            ->assertDispatched('toast', pesan: 'Agenda ditambahkan.')
            ->assertSet('formTerbuka', false)
            ->assertSee("Isra Mi'raj");

        $agenda = Kalender::query()->sole();
        $this->assertSame('2027-01-05', $agenda->mulai->toDateString());
        $this->assertSame('2027-01-05', $agenda->selesai->toDateString());

        $komponen->call('bukaUbah', $agenda->id)
            ->assertSet('judul', "Isra Mi'raj")
            ->set('selesai', '2027-01-06')
            ->call('simpan')
            ->assertDispatched('toast', pesan: 'Agenda diperbarui.');
        $this->assertSame('2027-01-06', $agenda->fresh()->selesai->toDateString());

        $komponen->call('hapus', $agenda->id)->assertDispatched('toast', pesan: 'Agenda dihapus.');
        $this->assertModelMissing($agenda);
    }

    public function test_validasi_agenda(): void
    {
        Livewire::actingAs(User::factory()->create()->assignRole(Peran::TataUsaha->value))
            ->test(self::HALAMAN)
            ->call('bukaTambah')
            ->set('judul', '')
            ->set('jenis', 'cuti')
            ->set('mulai', '2027-01-10')
            ->set('selesai', '2027-01-09')
            ->call('simpan')
            ->assertHasErrors(['judul' => 'required', 'jenis', 'selesai' => 'after_or_equal']);

        $this->assertSame(0, Kalender::query()->count());
    }

    public function test_akses_saja_hanya_bisa_melihat(): void
    {
        Kalender::factory()->libur('2027-01-01')->create(['judul' => 'Tahun Baru']);
        Role::findOrCreate('hanya-akses', 'web')->givePermissionTo(IzinAdministrasi::AksesAdministrasi->value);
        $pengguna = User::factory()->create()->assignRole('hanya-akses');

        $this->actingAs($pengguna)->get(route('administrasi.kalender', ['bulan' => '2027-01']))
            ->assertOk()
            ->assertSee('Tahun Baru')
            ->assertSee('20 <span', false)
            ->assertDontSee('+ Tambah agenda');

        $agenda = Kalender::query()->sole();
        Livewire::actingAs($pengguna)->test(self::HALAMAN)->call('hapus', $agenda->id)->assertForbidden();
        Livewire::actingAs($pengguna)->test(self::HALAMAN)->call('bukaTambah')->assertForbidden();
        $this->assertModelExists($agenda);
    }

    public function test_bulan_tidak_sah_kembali_ke_bulan_ini(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', config('sisfo.zona_waktu')));

        Livewire::actingAs(User::factory()->create()->assignRole(Peran::TataUsaha->value))
            ->test(self::HALAMAN, ['bulan' => '2027-13'])
            ->assertSet('bulan', '2027-03')
            ->call('geserBulan', 1)
            ->assertSet('bulan', '2027-04');
    }
}
