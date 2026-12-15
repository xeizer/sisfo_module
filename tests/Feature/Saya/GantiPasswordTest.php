<?php

namespace Tests\Feature\Saya;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class GantiPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_berhasil_diganti_dan_tanda_wajib_dihapus(): void
    {
        $user = User::factory()->wajibGantiPassword()->create(['password' => 'password-awal']);

        Livewire::actingAs($user)
            ->test('saya::ganti-password')
            ->set('passwordSaatIni', 'password-awal')
            ->set('passwordBaru', 'password-baru-123')
            ->set('passwordBaru_confirmation', 'password-baru-123')
            ->call('simpan')
            ->assertHasNoErrors()
            ->assertRedirect(route('saya.profil'));

        $user->refresh();
        $this->assertTrue(Hash::check('password-baru-123', $user->password));
        $this->assertFalse($user->wajib_ganti_password);
    }

    public function test_password_saat_ini_salah_ditolak(): void
    {
        $user = User::factory()->create(['password' => 'password-awal']);

        Livewire::actingAs($user)
            ->test('saya::ganti-password')
            ->set('passwordSaatIni', 'keliru')
            ->set('passwordBaru', 'password-baru-123')
            ->set('passwordBaru_confirmation', 'password-baru-123')
            ->call('simpan')
            ->assertHasErrors(['passwordSaatIni' => 'current_password'])
            ->assertSee('Password salah.');

        $this->assertTrue(Hash::check('password-awal', $user->fresh()->password));
    }

    public function test_password_baru_harus_beda_terkonfirmasi_dan_minimal_delapan_karakter(): void
    {
        $user = User::factory()->create(['password' => 'password-awal']);

        Livewire::actingAs($user)
            ->test('saya::ganti-password')
            ->set('passwordSaatIni', 'password-awal')
            ->set('passwordBaru', 'password-awal')
            ->set('passwordBaru_confirmation', 'password-awal')
            ->call('simpan')
            ->assertHasErrors(['passwordBaru' => 'different']);

        Livewire::actingAs($user)
            ->test('saya::ganti-password')
            ->set('passwordSaatIni', 'password-awal')
            ->set('passwordBaru', 'password-baru-123')
            ->set('passwordBaru_confirmation', 'password-lain-123')
            ->call('simpan')
            ->assertHasErrors(['passwordBaru' => 'confirmed'])
            ->assertSee('Konfirmasi password baru tidak cocok.');

        Livewire::actingAs($user)
            ->test('saya::ganti-password')
            ->set('passwordSaatIni', 'password-awal')
            ->set('passwordBaru', 'pendek')
            ->set('passwordBaru_confirmation', 'pendek')
            ->call('simpan')
            ->assertHasErrors('passwordBaru')
            ->assertSee('Password baru harus berisi minimal 8 karakter.');
    }
}
