<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HalamanSegeraTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_menampilkan_semua_modul_segera_di_layanan_digital(): void
    {
        $respons = $this->get('http://'.config('sisfo.domain').'/')
            ->assertOk()
            ->assertDontSee('Sedang Dalam Pengembangan')
            ->assertSee('Layanan digital sekolah');

        foreach (config('sisfo.modul_segera') as $subdomain => $modul) {
            $respons->assertSee($modul['nama'])
                ->assertSee('http://'.$subdomain.'.'.config('sisfo.domain'), false);
        }
    }

    public function test_setiap_subdomain_modul_menampilkan_halaman_sementara_di_jalur_apa_pun(): void
    {
        foreach (config('sisfo.modul_segera') as $subdomain => $modul) {
            foreach (['/', '/jalur/apa/saja'] as $jalur) {
                $this->get('http://'.$subdomain.'.'.config('sisfo.domain').$jalur)
                    ->assertOk()
                    ->assertSee($modul['nama'])
                    ->assertSee($modul['deskripsi'])
                    ->assertSee('Sedang Dalam Pengembangan');
            }
        }
    }

    public function test_subdomain_bk_tersedia(): void
    {
        $this->get('http://bk.'.config('sisfo.domain').'/')
            ->assertOk()
            ->assertSee('Bimbingan Konseling');
    }

    public function test_pengguna_yang_login_terlihat_namanya_di_halaman_sementara(): void
    {
        $user = User::factory()->create(['name' => 'Operator Sekolah']);

        $this->actingAs($user)
            ->get('http://bk.'.config('sisfo.domain').'/')
            ->assertOk()
            ->assertSee('Operator Sekolah')
            ->assertDontSee('>Masuk<', false);
    }

    public function test_subdomain_saya_tetap_halaman_login_bukan_halaman_sementara(): void
    {
        $this->get('http://saya.'.config('sisfo.domain').'/login')
            ->assertOk()
            ->assertDontSee('Sedang Dalam Pengembangan')
            ->assertSee('NISN / NIP / username / email');
    }
}
