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

    public function test_halaman_livewire_memuat_dialog_konfirmasi_bersama(): void
    {
        $waka = User::factory()->create()->assignRole(Peran::WakaSarpras->value);

        $this->actingAs($waka)->get(route('sarpras.referensi'))
            ->assertOk()
            ->assertSee('data-konfirmasi', false)
            ->assertSee('x-on:konfirmasi.window', false);
    }

    public function test_tidak_ada_lagi_wire_confirm_di_tampilan(): void
    {
        $berkasTampilan = collect([app_path('Modules'), resource_path('views')])
            ->flatMap(fn (string $folder): array => File::allFiles($folder))
            ->filter(fn ($berkas): bool => str_ends_with($berkas->getFilename(), '.blade.php'));

        $this->assertNotEmpty($berkasTampilan);
        foreach ($berkasTampilan as $berkas) {
            $this->assertDoesNotMatchRegularExpression('/wire:confirm[.\w]*=/', $berkas->getContents(), "{$berkas->getRelativePathname()} masih memakai wire:confirm; pakai dialog <x-sisfo.konfirmasi>.");
        }
    }

    public function test_sinkron_mengonfirmasi_lewat_form_sehingga_enter_juga_ditanya(): void
    {
        $admin = User::factory()->create()->assignRole(Peran::Admin->value);

        $this->actingAs($admin)->get(route('admin.sinkron'))
            ->assertOk()
            ->assertSee('<form x-on:submit.prevent="$dispatch(\'konfirmasi\'', false)
            ->assertDontSee('wire:submit="mulai"', false);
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
