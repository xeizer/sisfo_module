<?php

namespace Tests\Feature\Home;

use App\Models\User;
use App\Modules\Admin\Models\Berita;
use App\Modules\Admin\Models\Pengumuman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KabarSekolahPublikTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_tanpa_berita_dan_pengumuman_tidak_menampilkan_kabar_sekolah(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Kabar Sekolah')
            ->assertDontSee('href="'.route('home.berita').'"', false)
            ->assertDontSee('Semua pengumuman');
    }

    public function test_beranda_menampilkan_kabar_sekolah_pita_dan_menu(): void
    {
        Berita::factory()->create(['judul' => 'Juara LKS Kota', 'slug' => 'juara-lks-kota', 'terbit_pada' => now()->subDay()]);
        Berita::factory()->draf()->create(['judul' => 'Berita Draf Rahasia']);
        Berita::factory()->terjadwal()->create(['judul' => 'Berita Terjadwal Nanti']);
        Pengumuman::factory()->penting()->create(['judul' => 'Pendaftaran SPMB Dibuka', 'slug' => 'pendaftaran-spmb']);
        Pengumuman::factory()->penting()->berakhir()->create(['judul' => 'Pengumuman Penting Lama']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Kabar Sekolah')
            ->assertSee('Juara LKS Kota')
            ->assertSee(route('home.berita.show', 'juara-lks-kota'), false)
            ->assertSee('href="'.route('home.berita').'"', false)
            ->assertSee('href="'.route('home.pengumuman').'"', false)
            ->assertSee(route('home.pengumuman.show', 'pendaftaran-spmb'), false)
            ->assertDontSee('Berita Draf Rahasia')
            ->assertDontSee('Berita Terjadwal Nanti')
            ->assertDontSee('Pengumuman Penting Lama');
    }

    public function test_daftar_berita_hanya_yang_terbit_dan_bisa_dicari(): void
    {
        Berita::factory()->create(['judul' => 'Upacara Hari Guru']);
        Berita::factory()->create(['judul' => 'Kunjungan Industri']);
        Berita::factory()->draf()->create(['judul' => 'Draf Tersembunyi']);

        $this->get(route('home.berita'))
            ->assertOk()
            ->assertSee('Upacara Hari Guru')
            ->assertSee('Kunjungan Industri')
            ->assertDontSee('Draf Tersembunyi');

        $this->get(route('home.berita', ['cari' => 'UPACARA']))
            ->assertOk()
            ->assertSee('Upacara Hari Guru')
            ->assertDontSee('Kunjungan Industri');
    }

    public function test_detail_berita_draf_dan_terjadwal_404(): void
    {
        $draf = Berita::factory()->draf()->create();
        $terjadwal = Berita::factory()->terjadwal()->create();

        $this->get(route('home.berita.show', $draf->slug))->assertNotFound();
        $this->get(route('home.berita.show', $terjadwal->slug))->assertNotFound();
        $this->get(route('home.berita.show', 'tidak-ada'))->assertNotFound();
    }

    public function test_detail_berita_merender_markdown_aman_tanpa_nama_penulis(): void
    {
        $penulis = User::factory()->create(['name' => 'Penulis Rahasia Sekali']);
        $berita = Berita::factory()->create([
            'judul' => 'Prestasi Siswa',
            'isi' => "## Persiapan\n\n**juara 1** <script>alert('x')</script> <img src=x onerror=alert(1)>\n\n[jahat](javascript:alert(1)) [baik](https://contoh.sch.id)",
            'penulis_id' => $penulis->id,
        ]);
        $lainnya = Berita::factory()->create(['judul' => 'Berita Lain Terbaru']);

        $this->get(route('home.berita.show', $berita->slug))
            ->assertOk()
            ->assertSee('<h2>Persiapan</h2>', false)
            ->assertSee('<strong>juara 1</strong>', false)
            ->assertSee('href="https://contoh.sch.id"', false)
            ->assertDontSee("<script>alert('x')</script>", false)
            ->assertDontSee('onerror=', false)
            ->assertDontSee('javascript:alert', false)
            ->assertDontSee('Penulis Rahasia Sekali')
            ->assertSee('property="og:type" content="article"', false)
            ->assertSee('rel="canonical" href="'.route('home.berita.show', $berita->slug).'"', false)
            ->assertSee('Berita lainnya')
            ->assertSee($lainnya->judul);
    }

    public function test_daftar_pengumuman_penting_di_atas_dan_yang_berakhir_disembunyikan(): void
    {
        Pengumuman::factory()->create(['judul' => 'Pengumuman Biasa Baru', 'terbit_pada' => now()->subHour()]);
        Pengumuman::factory()->penting()->create(['judul' => 'Pengumuman Penting Lama', 'terbit_pada' => now()->subDays(5)]);
        Pengumuman::factory()->berakhir()->create(['judul' => 'Sudah Berakhir Kemarin']);
        Pengumuman::factory()->draf()->create(['judul' => 'Masih Draf']);

        $this->get(route('home.pengumuman'))
            ->assertOk()
            ->assertSeeInOrder(['Pengumuman Penting Lama', 'Pengumuman Biasa Baru'])
            ->assertDontSee('Sudah Berakhir Kemarin')
            ->assertDontSee('Masih Draf');
    }

    public function test_detail_pengumuman_berakhir_tetap_bisa_dibuka_dengan_label(): void
    {
        $berakhir = Pengumuman::factory()->berakhir()->create(['lampiran' => 'pengumuman/abc123.pdf']);
        $draf = Pengumuman::factory()->draf()->create();

        $this->get(route('home.pengumuman.show', $berakhir->slug))
            ->assertOk()
            ->assertSee('Sudah berakhir')
            ->assertSee(asset('storage/pengumuman/abc123.pdf'), false)
            ->assertSee('PDF');

        $this->get(route('home.pengumuman.show', $draf->slug))->assertNotFound();
    }
}
