<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\LogSync;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private const string URL_ADMIN = 'http://admin.sisfo.test/';

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get(self::URL_ADMIN)->assertRedirect(route('saya.login'));
    }

    public function test_pengguna_biasa_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(self::URL_ADMIN)
            ->assertForbidden();
    }

    public function test_super_admin_bisa_membuka_admin_dan_lolos_semua_gate(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->get(self::URL_ADMIN)->assertOk();

        $this->assertTrue(Gate::forUser($superAdmin)->allows(IzinAdmin::AksesAdmin->value));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('izin-yang-belum-didefinisikan'));
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows(IzinAdmin::AksesAdmin->value));
    }

    public function test_layout_admin_berisi_admin_area_menu_dan_bar_atas(): void
    {
        $respons = $this->actingAs(User::factory()->superAdmin()->create(['name' => 'Operator Sekolah']))
            ->get(self::URL_ADMIN)
            ->assertOk()
            ->assertSee('<title>Beranda Admin · Sisfo SMKN 7 Pontianak</title>', false)
            ->assertSee('Admin Area')
            ->assertSee(asset('images/logo.png'), false)
            ->assertSee('aria-label="Notifikasi"', false)
            ->assertSee('aria-label="Pesan"', false)
            ->assertSee('Sinkron Dapodik semester 20261 berhasil')
            ->assertSee('Wakasek Kurikulum: mohon cek data rombel XI')
            ->assertSee('OS')
            ->assertSee('Operator Sekolah')
            ->assertSee('action="'.route('saya.keluar').'"', false);

        foreach (['Beranda', 'Pengguna', 'Hak Akses', 'Sinkron Dapodik', 'Data Master', 'Siswa', 'GTK', 'Rombel', 'Pengaturan', 'Aplikasi Lain'] as $menu) {
            $respons->assertSee($menu);
        }

        $respons->assertSee('Segera')
            ->assertSeeInOrder(['Utama', 'Beranda', 'Pengguna', 'Hak Akses', 'Data', 'Sinkron Dapodik', 'Sistem', 'Pengaturan']);
    }

    public function test_breadcrumb_dan_judul_mengikuti_halaman_aktif(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(self::URL_ADMIN)
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSeeInOrder(['aria-label="Breadcrumb"', 'Admin', 'Beranda', '</nav>'], false)
            ->assertSee('<p class="truncate text-base font-bold text-slate-900">Beranda</p>', false);
    }

    public function test_menu_internal_memakai_wire_navigate_dan_aplikasi_lain_tidak(): void
    {
        $respons = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(self::URL_ADMIN)
            ->assertOk();

        $html = $respons->getContent();

        $this->assertMatchesRegularExpression('/<a x-ref="pemicu" href="'.preg_quote(route('admin.beranda'), '/').'" wire:navigate/', $html);

        $tautanModulLain = [route('home'), route('saya.profil')];

        foreach (array_keys(config('sisfo.modul_segera')) as $kode) {
            $tautanModulLain[] = route('segera.'.$kode);
        }

        foreach ($tautanModulLain as $url) {
            $this->assertStringContainsString('href="'.$url.'"', $html);
            $this->assertDoesNotMatchRegularExpression('/href="'.preg_quote($url, '/').'"[^>]*wire:navigate/', $html, "Tautan {$url} lintas modul tidak boleh memakai wire:navigate.");
        }

        $this->assertArrayNotHasKey('admin', config('sisfo.modul_segera'), 'Admin sudah menjadi modul sungguhan.');
    }

    public function test_sapaan_mengikuti_jam_wib(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Budi']);

        $kasus = [
            '2026-12-17 00:30:00' => 'Selamat pagi',  // 07.30 WIB
            '2026-12-17 05:00:00' => 'Selamat siang', // 12.00 WIB
            '2026-12-17 09:00:00' => 'Selamat sore',  // 16.00 WIB
            '2026-12-17 13:00:00' => 'Selamat malam', // 20.00 WIB
        ];

        foreach ($kasus as $waktuUtc => $sapaan) {
            $this->travelTo(now('UTC')->parse($waktuUtc));

            $this->actingAs($superAdmin)
                ->get(self::URL_ADMIN)
                ->assertOk()
                ->assertSee($sapaan.', Budi')
                ->assertSee('Kamis, 17 Desember 2026');
        }
    }

    public function test_beranda_menampilkan_ringkasan_data_master(): void
    {
        $semester = Semester::factory()->aktif()->create();
        Siswa::factory()->count(3)->create();
        Siswa::factory()->create(['aktif' => false]);
        Gtk::factory()->count(2)->create();
        Rombel::factory()->count(2)->create(['semester_id' => $semester->semester_id]);
        $this->travelTo(now('UTC')->parse('2026-12-17 02:15:00'));
        LogSync::create([
            'mulai_at' => now(),
            'selesai_at' => now(),
            'status' => 'berhasil',
            'ringkasan' => [
                'siswa' => ['total' => 4, 'baru' => 12, 'dinonaktifkan' => 3, 'aktif_kembali' => 0],
                'gtk' => ['total' => 4, 'baru' => 0, 'dinonaktifkan' => 0, 'aktif_kembali' => 0],
            ],
        ]);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(self::URL_ADMIN)
            ->assertOk()
            ->assertSeeInOrder(['Siswa aktif', '3', 'GTK aktif', '4', 'Rombel semester aktif', '2'])
            ->assertSee('Berhasil')
            ->assertSee('17 Desember 2026, 09:15 WIB')
            ->assertSee('+12 baru · 3 dinonaktifkan pada sinkron terakhir')
            ->assertSee('Tidak ada perubahan pada sinkron terakhir')
            ->assertSee($semester->tahun_ajaran);
    }

    public function test_beranda_tanpa_data_menampilkan_keterangan_kosong(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(self::URL_ADMIN)
            ->assertOk()
            ->assertSee('Belum ada semester aktif')
            ->assertSee('Belum pernah sinkron.')
            ->assertSee('Belum ada data sinkron');
    }
}
