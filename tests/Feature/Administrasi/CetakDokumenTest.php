<?php

namespace Tests\Feature\Administrasi;

use App\Models\Pengaturan;
use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Administrasi\Services\PembuatPdf;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CetakDokumenTest extends TestCase
{
    use RefreshDatabase;

    private const string HALAMAN = 'administrasi::beranda';

    private const string URL_CLOUDFLARE = 'api.cloudflare.com/*';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'laravel-pdf.driver' => 'cloudflare',
            'laravel-pdf.cloudflare.api_token' => 'token-uji',
            'laravel-pdf.cloudflare.account_id' => 'akun-uji',
        ]);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function pencetak(): User
    {
        return User::factory()->create()->assignRole(Peran::TataUsaha->value);
    }

    private function batasLaju(): PromiseInterface
    {
        return Http::response('{"success":false,"errors":[{"code":2001,"message":"Rate limit exceeded"}]}', 429);
    }

    public function test_cetak_mengunduh_pdf_dan_html_tidak_berisi_url_lokal(): void
    {
        Http::fake([self::URL_CLOUDFLARE => Http::response('%PDF-palsu', 200)]);

        Livewire::actingAs($this->pencetak())
            ->test(self::HALAMAN)
            ->call('cetak', DokumenCetak::AbsensiGuruMengajar->value)
            ->assertFileDownloaded('absensi-guru-mengajar.pdf', '%PDF-palsu');

        Http::assertSent(function (Request $request): bool {
            $html = $request['html'];

            return str_contains($request->url(), '/accounts/akun-uji/')
                && ($request['pdfOptions']['landscape'] ?? false) === true
                && str_contains($html, 'ABSENSI GURU MENGAJAR')
                && str_contains($html, 'SMK NEGERI 7 PONTIANAK')
                && substr_count($html, 'data:image/') === 2
                && ! str_contains($html, config('sisfo.domain'))
                && ! str_contains($html, '/storage/')
                && ! str_contains($html, 'http://');
        });
    }

    public function test_buku_piket_berisi_rombel_kelas_semester_aktif_urut_abjad(): void
    {
        $aktif = Semester::factory()->aktif()->create();
        Rombel::factory()->for($aktif)->create(['nama' => 'XI TKJ. B']);
        Rombel::factory()->for($aktif)->create(['nama' => 'X AKL. A']);
        Rombel::factory()->for($aktif)->create(['nama' => 'XII TSM']);
        Rombel::factory()->for($aktif)->ekskul()->create(['nama' => 'Ekskul Pramuka']);
        Rombel::factory()->for($aktif)->create(['nama' => 'X LAMA', 'aktif' => false]);
        Rombel::factory()->for(Semester::factory())->create(['nama' => 'X SEMESTER LALU']);

        $this->assertSame(
            [['X', 'AKL', 'A'], ['XI', 'TKJ', 'B'], ['XII', 'TSM', '']],
            app(PembuatPdf::class)->rombelKelas(),
        );

        $html = app(PembuatPdf::class)->html(DokumenCetak::BukuPiket);
        $this->assertStringContainsString('BUKU PIKET SEKOLAH', $html);
        $this->assertStringNotContainsString('Pramuka', $html);
        $this->assertStringNotContainsString('SEMESTER LALU', $html);
    }

    public function test_pejabat_kosong_dicetak_titik_titik_dan_pejabat_terisi_dicetak_nama_nip(): void
    {
        $html = app(PembuatPdf::class)->html(DokumenCetak::AbsensiGuruMengajar);
        $this->assertStringContainsString('NIP <span class="titik">', $html);

        $gtk = Gtk::factory()->create(['nama' => 'Juni Yardi', 'gelar_belakang' => 'S.Pd', 'nip' => '198006072008021001']);
        PenandaTangan::query()->where('kode', 'waka-kurikulum')->update(['ptk_id' => $gtk->ptk_id]);

        $html = app(PembuatPdf::class)->html(DokumenCetak::AbsensiGuruMengajar);
        $this->assertStringContainsString('<b>'.e($gtk->nama_lengkap).'</b>', $html);
        $this->assertStringContainsString('NIP 198006072008021001', $html);
    }

    public function test_scan_tanda_tangan_hanya_ikut_bila_diminta(): void
    {
        Storage::fake(PenandaTangan::DISK_SCAN);
        $jalur = UploadedFile::fake()->image('ttd.png', 200, 100)->store('administrasi/ttd', PenandaTangan::DISK_SCAN);
        PenandaTangan::query()->where('kode', 'waka-kurikulum')->update(['ttd_scan' => $jalur]);

        $pembuat = app(PembuatPdf::class);
        $this->assertSame(2, substr_count($pembuat->html(DokumenCetak::AbsensiGuruMengajar), 'data:image/'));
        $this->assertSame(3, substr_count($pembuat->html(DokumenCetak::AbsensiGuruMengajar, pakaiScan: true), 'data:image/'));
    }

    public function test_cetakan_sama_diambil_dari_cache_dan_perubahan_kop_membuat_pdf_baru(): void
    {
        Http::fake([self::URL_CLOUDFLARE => Http::response('%PDF-palsu', 200)]);
        $pembuat = app(PembuatPdf::class);

        $pembuat->buat(DokumenCetak::BukuPiket);
        $pembuat->buat(DokumenCetak::BukuPiket);
        Http::assertSentCount(1);

        Pengaturan::simpan([PembuatPdf::KOP_BARIS_3 => 'Alamat baru']);
        $pembuat->buat(DokumenCetak::BukuPiket);
        Http::assertSentCount(2);
    }

    public function test_batas_laju_dicoba_ulang_dengan_jeda(): void
    {
        Http::fake([self::URL_CLOUDFLARE => Http::sequence()->pushResponse($this->batasLaju())->push('%PDF-berhasil', 200)]);

        $this->assertSame('%PDF-berhasil', app(PembuatPdf::class)->buat(DokumenCetak::BukuPiket));
        Http::assertSentCount(2);
        Sleep::assertSequence([Sleep::for(4)->seconds()]);
    }

    public function test_gagal_terus_menampilkan_toast_gagal_tanpa_unduhan(): void
    {
        Http::fake([self::URL_CLOUDFLARE => $this->batasLaju()]);

        Livewire::actingAs($this->pencetak())
            ->test(self::HALAMAN)
            ->call('cetak', DokumenCetak::BukuPiket->value)
            ->assertNoFileDownloaded()
            ->assertDispatched('toast', jenis: 'gagal');

        Http::assertSentCount(3);
        Sleep::assertSequence([Sleep::for(4)->seconds(), Sleep::for(8)->seconds()]);
    }

    public function test_galat_selain_batas_laju_tidak_dicoba_ulang(): void
    {
        Http::fake([self::URL_CLOUDFLARE => Http::response('{"success":false,"errors":[{"code":10000,"message":"Authentication error"}]}', 403)]);

        Livewire::actingAs($this->pencetak())
            ->test(self::HALAMAN)
            ->call('cetak', DokumenCetak::AbsensiGuruMengajar->value)
            ->assertNoFileDownloaded()
            ->assertDispatched('toast', pesan: 'PDF gagal dibuat. Periksa koneksi internet lalu coba lagi beberapa saat.', jenis: 'gagal');

        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_tanpa_izin_cetak_ditolak_dan_cloudflare_tidak_dipanggil(): void
    {
        Http::fake();
        Role::findOrCreate('hanya-akses', 'web')->givePermissionTo(IzinAdministrasi::AksesAdministrasi->value);

        Livewire::actingAs(User::factory()->create()->assignRole('hanya-akses'))
            ->test(self::HALAMAN)
            ->call('cetak', DokumenCetak::BukuPiket->value)
            ->assertForbidden();

        Http::assertNothingSent();
    }
}
