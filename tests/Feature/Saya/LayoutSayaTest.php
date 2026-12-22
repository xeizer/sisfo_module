<?php

namespace Tests\Feature\Saya;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LayoutSayaTest extends TestCase
{
    use RefreshDatabase;

    private const string URL_SAYA = 'http://saya.sisfo.test';

    public function test_halaman_saya_memakai_layout_saya_dengan_wire_navigate_di_menu_modul(): void
    {
        $user = User::factory()->create(['name' => 'Operator Sekolah']);

        $this->actingAs($user)
            ->get(self::URL_SAYA.'/')
            ->assertOk()
            ->assertSee('<title>Profil · Sisfo SMKN 7 Pontianak</title>', false)
            ->assertSee('href="'.route('saya.ganti-password').'" wire:navigate', false)
            ->assertSee('href="'.route('saya.profil').'" wire:navigate', false)
            ->assertSee('Operator Sekolah')
            ->assertSee('Keluar')
            ->assertSee('data-csrf', false);
    }

    public function test_link_lintas_modul_tidak_memakai_wire_navigate(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(self::URL_SAYA.'/ganti-password')
            ->assertOk()
            ->assertSee('href="'.route('home').'" class=', false)
            ->assertDontSee('href="'.route('home').'" wire:navigate', false);
    }

    public function test_halaman_login_memakai_layout_tamu_tanpa_menu_modul(): void
    {
        $this->get(self::URL_SAYA.'/login')
            ->assertOk()
            ->assertSee('<title>Masuk · Sisfo SMKN 7 Pontianak</title>', false)
            ->assertDontSee('Ganti password')
            ->assertSee('data-csrf', false);
    }

    public function test_notifikasi_flash_tampil_sebagai_toast(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->withSession(['status' => 'Password berhasil diganti.', 'peringatan' => 'Lengkapi profil Anda.', 'gagal' => 'Gagal <b>menyimpan</b>.'])
            ->get(self::URL_SAYA.'/')
            ->assertOk()
            ->assertSee('data-toast', false)
            ->assertDontSee('Gagal <b>menyimpan</b>.', false)
            ->assertDontSee('border-emerald-200 bg-emerald-50', false)
            ->getContent();

        $toast = substr($html, strpos($html, 'data-toast') - 2000);

        // Data awal toast dikirim lewat @js (JSON), lengkap dengan jenisnya.
        $this->assertMatchesRegularExpression('/x-init="[^"]*Password berhasil diganti\./', $toast);
        foreach (['berhasil', 'peringatan', 'gagal', 'Lengkapi profil Anda.'] as $isi) {
            $this->assertStringContainsString($isi, $toast);
        }
    }

    public function test_flash_di_halaman_login_tampil_sebagai_toast(): void
    {
        $this->withSession(['status' => 'Anda sudah keluar.'])
            ->get(self::URL_SAYA.'/login')
            ->assertOk()
            ->assertSee('data-toast', false)
            ->assertSee('Anda sudah keluar.');
    }

    public function test_halaman_sementara_tidak_memuat_skrip_livewire(): void
    {
        // Status "sudah merender komponen" milik Livewire bersifat statis dan bisa terbawa
        // dari tes sebelumnya dalam proses PHPUnit yang sama; di production tiap request bersih.
        Livewire::flushState();

        $this->get('http://bk.'.config('sisfo.domain').'/')
            ->assertOk()
            ->assertSee('Bimbingan Konseling')
            ->assertDontSee('data-csrf', false);
    }
}
