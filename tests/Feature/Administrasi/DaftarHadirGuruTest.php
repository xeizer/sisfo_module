<?php

namespace Tests\Feature\Administrasi;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Enums\GolonganJabatan;
use App\Modules\Administrasi\Enums\KelompokPegawai;
use App\Modules\Administrasi\Models\Kalender;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Administrasi\Services\PembuatPdf;
use App\Modules\Administrasi\Services\SusunanGuru;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\TestCase;

class DaftarHadirGuruTest extends TestCase
{
    use RefreshDatabase;

    private function gtk(string $nama, string $status = 'PNS', array $lain = []): Gtk
    {
        return Gtk::factory()->create(['nama' => $nama, 'gelar_depan' => null, 'gelar_belakang' => null, 'status_kepegawaian' => $status, 'jenis_ptk' => 'Guru', 'jabatan_ptk' => 'Guru Mapel', ...$lain]);
    }

    private function jadikanPejabat(string $kode, Gtk $gtk): void
    {
        PenandaTangan::query()->where('kode', $kode)->update(['ptk_id' => $gtk->ptk_id]);
    }

    /**
     * @return list<string>
     */
    private function namaKelompok(KelompokPegawai $kelompok): array
    {
        return array_column(app(SusunanGuru::class)->menurutKelompok([$kelompok])[$kelompok->value], 'nama');
    }

    public function test_urutan_kepala_waka_kajur_wali_kelas_guru_lalu_staf_tu(): void
    {
        $semester = Semester::factory()->aktif()->create();
        $this->gtk('Zaki Guru');
        $this->gtk('Ani Guru');
        $this->gtk('Budi Tendik', lain: ['jenis_ptk' => 'Tenaga Kependidikan']);
        $wali = $this->gtk('Yani Wali');
        $wakaSekaligusWali = $this->gtk('Xena Waka');
        $wakaKurikulum = $this->gtk('Wira Waka');
        $kajur = $this->gtk('Candra Kajur');
        $this->gtk('Vivi Kepala', lain: ['jenis_ptk' => 'Kepala Sekolah', 'jabatan_ptk' => 'Kepala Sekolah']);
        $this->gtk('Nonaktif Guru', lain: ['aktif' => false]);

        $this->jadikanPejabat('waka-kurikulum', $wakaKurikulum);
        $this->jadikanPejabat('waka-humas', $wakaSekaligusWali);
        PenandaTangan::factory()->create(['kode' => 'kajur-tjkt', 'golongan' => GolonganJabatan::Kajur, 'ptk_id' => $kajur->ptk_id]);
        PenandaTangan::factory()->create(['kode' => 'pembina-osis', 'golongan' => GolonganJabatan::Lainnya, 'ptk_id' => $this->gtk('Aldo Pembina')->ptk_id]);
        foreach ([$wali, $wakaSekaligusWali] as $waliKelas) {
            Rombel::factory()->for($semester)->create(['ptk_id' => $waliKelas->ptk_id]);
        }

        $this->assertSame(
            ['VIVI KEPALA', 'WIRA WAKA', 'XENA WAKA', 'CANDRA KAJUR', 'YANI WALI', 'ALDO PEMBINA', 'ANI GURU', 'ZAKI GURU', 'BUDI TENDIK'],
            $this->namaKelompok(KelompokPegawai::Pns),
        );
    }

    public function test_pengelompokan_status_kepegawaian(): void
    {
        $this->gtk('Pns Satu');
        $this->gtk('Pppk Satu', 'PPPK');
        $this->gtk('Paruh Waktu', 'PPPK Paruh Waktu');
        $this->gtk('Honor Guru', 'Guru Honor Sekolah');
        $this->gtk('Honor Tendik', 'Tenaga Honor Sekolah');

        $this->assertSame(['PNS SATU'], $this->namaKelompok(KelompokPegawai::Pns));
        $this->assertSame(['PARUH WAKTU', 'PPPK SATU'], $this->namaKelompok(KelompokPegawai::Pppk));
        $this->assertSame(['HONOR GURU', 'HONOR TENDIK'], $this->namaKelompok(KelompokPegawai::TidakTetap));
        $this->assertSame(['pns' => 1, 'pppk' => 2, 'tidak-tetap' => 2], app(SusunanGuru::class)->jumlahPerKelompok());
    }

    public function test_format_nama_dan_nip(): void
    {
        $gtk = $this->gtk('Juni Yardi', lain: ['gelar_belakang' => 'S.Pd', 'nip' => '198006072008021001']);

        $this->assertSame('JUNI YARDI, S.Pd', SusunanGuru::namaTampil($gtk));
        $this->assertSame('19800607 200802 1 001', SusunanGuru::formatNip($gtk->nip));
        $this->assertSame('URAY IDA, S.Pd', SusunanGuru::namaTampil(new Gtk(['nama' => 'Uray Ida, S.Pd'])), 'Gelar yang tertulis di nama tidak ikut dibesarkan.');
        $this->assertNull(SusunanGuru::formatNip(null));
        $this->assertSame('12345', SusunanGuru::formatNip('12345'));
    }

    public function test_potong_halaman_menjaga_tanda_tangan_tidak_sendirian(): void
    {
        $pembuat = app(PembuatPdf::class);
        $hitung = fn (int $jumlah): array => array_map('count', $pembuat->potongHalaman(range(1, $jumlah)));

        $this->assertSame([5], $hitung(5));
        $this->assertSame([10], $hitung(10));
        $this->assertSame([6, 5], $hitung(11));
        $this->assertSame([7, 7], $hitung(14));
        $this->assertSame([14, 10], $hitung(24));
        $this->assertSame([14, 6, 5], $hitung(25));
        $this->assertSame([14, 14, 1], $hitung(29));
        $this->assertSame(range(15, 24), array_map(fn (int $i): int => $i + 1, array_keys($pembuat->potongHalaman(range(1, 24))[1])), 'Nomor urut berlanjut di halaman berikutnya.');
    }

    public function test_html_daftar_hadir_tanpa_kolom_libur_dan_jumlah_hari_efektif(): void
    {
        Kalender::factory()->libur('2027-01-01')->create();
        Kalender::factory()->libur('2027-01-05')->create();
        foreach (range(1, 16) as $i) {
            $this->gtk('Guru Pns '.$i);
        }
        $this->gtk('Guru Honor', 'Guru Honor Sekolah', ['nip' => null]);
        $kepala = $this->gtk('Kepala Sekolah Kita', lain: ['nip' => '196701122003122003']);
        $this->jadikanPejabat('kepala-sekolah', $kepala);

        $html = app(PembuatPdf::class)->html(DokumenCetak::DaftarHadirGuru, opsi: [
            'bulan' => CarbonImmutable::parse('2027-01-01'),
            'kelompok' => [KelompokPegawai::Pns, KelompokPegawai::TidakTetap],
        ]);

        $this->assertStringContainsString('DAFTAR HADIR GURU PNS SMKN 7 PONTIANAK', $html);
        $this->assertStringContainsString('DAFTAR HADIR GURU DAN STAF TU TIDAK TETAP', $html);
        $this->assertStringNotContainsString('STAF TU PPPK', $html);
        $this->assertStringContainsString('TAHUN PELAJARAN 2026/2027', $html);
        $this->assertStringContainsString('BULAN : JANUARI 2027', $html);
        $this->assertStringContainsString('Senin, 04-Jan', $html);
        $this->assertStringNotContainsString('Jumat, 01-Jan', $html);
        $this->assertStringNotContainsString('Selasa, 05-Jan', $html);
        $this->assertSame(17 + 1, substr_count($html, '<td class="c">19</td>'), 'Setiap orang mendapat Jumlah = 19 hari efektif.');
        $this->assertStringContainsString('Halaman 2 dari 2', $html);
        $this->assertSame(3, substr_count($html, '<section class="halaman">'), 'PNS 2 halaman + Tidak Tetap 1 halaman.');
        $this->assertSame(2, substr_count($html, 'MENGETAHUI,'), 'Tanda tangan di akhir tiap kelompok.');
        $this->assertSame(3, substr_count($html, '<table class="kop">'), 'Kop di setiap halaman.');
        $this->assertStringContainsString('<b>Kepala Sekolah Kita</b>', $html);
        $this->assertStringContainsString('NIP 19670112 200312 2 003', $html);
    }

    public function test_tahun_pelajaran_mengikuti_bulan(): void
    {
        $pembuat = app(PembuatPdf::class);

        $this->assertSame('2026/2027', $pembuat->dataDaftarHadir(['bulan' => CarbonImmutable::parse('2026-07-01')])['tahunPelajaran']);
        $this->assertSame('2026/2027', $pembuat->dataDaftarHadir(['bulan' => CarbonImmutable::parse('2027-06-01')])['tahunPelajaran']);
        $this->assertSame('2027/2028', $pembuat->dataDaftarHadir(['bulan' => CarbonImmutable::parse('2027-07-01')])['tahunPelajaran']);
    }

    public function test_cetak_dari_halaman_mengunduh_pdf_bulan_terpilih(): void
    {
        config(['laravel-pdf.driver' => 'cloudflare', 'laravel-pdf.cloudflare.api_token' => 'token-uji', 'laravel-pdf.cloudflare.account_id' => 'akun-uji']);
        Http::preventStrayRequests();
        Http::fake(['api.cloudflare.com/*' => Http::response('%PDF-palsu', 200)]);
        Sleep::fake();
        $this->gtk('Guru Pppk', 'PPPK');
        $tu = User::factory()->create()->assignRole(Peran::TataUsaha->value);

        Livewire::actingAs($tu)
            ->test('administrasi::beranda')
            ->set('bulan', '2027-01')
            ->set('kelompok', [])
            ->call('cetak', DokumenCetak::DaftarHadirGuru->value)
            ->assertHasErrors('kelompok')
            ->assertNoFileDownloaded()
            ->set('kelompok', [KelompokPegawai::Pppk->value])
            ->call('cetak', DokumenCetak::DaftarHadirGuru->value)
            ->assertHasNoErrors()
            ->assertFileDownloaded('daftar-hadir-guru-2027-01.pdf');

        Http::assertSent(fn (Request $request): bool => str_contains($request['html'], 'GURU PPPK') && str_contains($request['html'], 'JANUARI 2027'));
    }
}
