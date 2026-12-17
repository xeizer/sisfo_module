<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class PutusSessionTest extends TestCase
{
    use RefreshDatabase;

    private function urlProfil(): string
    {
        return 'http://saya.'.config('sisfo.domain').'/';
    }

    /**
     * Session seperti hasil login sungguhan: berisi sidik jari password saat login.
     *
     * @return array<string, string>
     */
    private function sessionLogin(User $user): array
    {
        return ['password_hash_web' => Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword())];
    }

    public function test_session_putus_setelah_admin_mereset_password(): void
    {
        $budi = User::factory()->create(['name' => 'Budi']);
        $sessionBudi = $this->sessionLogin($budi);

        $this->actingAs(User::factory()->create()->assignRole(Peran::Admin->value));
        Livewire::test('admin::pengguna')->call('resetPassword', $budi->id);

        $this->actingAs($budi->fresh())
            ->withSession($sessionBudi)
            ->get($this->urlProfil())
            ->assertRedirect(route('saya.login'));

        $this->assertGuest();
    }

    public function test_session_tetap_berlaku_bila_password_tidak_berubah(): void
    {
        $budi = User::factory()->create();

        $this->actingAs($budi)
            ->withSession($this->sessionLogin($budi))
            ->get($this->urlProfil())
            ->assertOk();

        $this->assertAuthenticatedAs($budi);
    }

    public function test_cookie_ingat_saya_tidak_berlaku_setelah_password_direset(): void
    {
        $budi = User::factory()->create(['remember_token' => 'token-ingat-saya']);
        $cookie = $budi->id.'|token-ingat-saya|'.Auth::guard('web')->hashPasswordForCookie($budi->getAuthPassword());
        $namaCookie = Auth::guard('web')->getRecallerName();

        $this->withCookie($namaCookie, $cookie)->get($this->urlProfil())->assertOk();
        Auth::forgetGuards();
        $this->flushSession();

        $budi->update(['password' => 'password-baru-dari-admin']);

        $this->withCookie($namaCookie, $cookie)
            ->get($this->urlProfil())
            ->assertRedirect(route('saya.login'));

        $this->assertGuest();
    }
}
