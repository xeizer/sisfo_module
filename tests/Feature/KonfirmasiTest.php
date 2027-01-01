<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Sarpras\Models\Kategori;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class KonfirmasiTest extends TestCase
{
    use RefreshDatabase;

    /** Modul yang seluruh konfirmasinya sudah memakai dialog bersama. */
    private const array MODUL_BERSIH = ['Sarpras'];

    public function test_halaman_livewire_memuat_dialog_konfirmasi_bersama(): void
    {
        $waka = User::factory()->create()->assignRole(Peran::WakaSarpras->value);

        $this->actingAs($waka)->get(route('sarpras.referensi'))
            ->assertOk()
            ->assertSee('data-konfirmasi', false)
            ->assertSee('x-on:konfirmasi.window', false);
    }

    public function test_modul_yang_sudah_bersih_tidak_memakai_wire_confirm_lagi(): void
    {
        foreach (self::MODUL_BERSIH as $modul) {
            foreach (File::allFiles(app_path("Modules/{$modul}/Resources/views")) as $berkas) {
                $this->assertStringNotContainsString('wire:confirm', $berkas->getContents(), "{$berkas->getRelativePathname()} masih memakai wire:confirm; pakai dialog <x-sisfo.konfirmasi>.");
            }
        }
    }

    public function test_teks_konfirmasi_dari_data_pengguna_di_escape(): void
    {
        $waka = User::factory()->create()->assignRole(Peran::WakaSarpras->value);
        Kategori::factory()->create(['nama' => 'Kaca "Pecah" <b>tebal</b>']);

        $this->actingAs($waka)->get(route('sarpras.referensi'))
            ->assertOk()
            ->assertSee("\$dispatch('konfirmasi'", false)
            ->assertDontSee('<b>tebal</b>', false);
    }
}
