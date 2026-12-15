<?php

namespace Tests\Feature\Saya;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_membuat_super_admin_baru_tanpa_menampilkan_password(): void
    {
        $this->artisan('saya:super-admin')
            ->expectsQuestion('Username super-admin', 'Operator')
            ->expectsQuestion('Nama lengkap', 'Operator Sekolah')
            ->expectsQuestion('Email (boleh kosong)', '')
            ->expectsQuestion('Password', 'rahasia-super-123')
            ->expectsQuestion('Ulangi password', 'rahasia-super-123')
            ->doesntExpectOutputToContain('rahasia-super-123')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame('operator', $user->username);
        $this->assertNull($user->email);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue(Hash::check('rahasia-super-123', $user->password));
    }

    public function test_pemindahan_super_admin_butuh_konfirmasi_dan_tetap_hanya_satu(): void
    {
        $lama = User::factory()->superAdmin()->create(['username' => 'lama']);
        $baru = User::factory()->create(['username' => 'baru']);

        $this->artisan('saya:super-admin')
            ->expectsQuestion('Username super-admin', 'baru')
            ->expectsConfirmation('Super-admin saat ini adalah "lama". Pindahkan ke "baru"?', 'no')
            ->assertFailed();

        $this->assertTrue($lama->fresh()->isSuperAdmin());

        $this->artisan('saya:super-admin')
            ->expectsQuestion('Username super-admin', 'baru')
            ->expectsConfirmation('Super-admin saat ini adalah "lama". Pindahkan ke "baru"?', 'yes')
            ->expectsQuestion('Password baru (kosongkan bila tidak diganti)', '')
            ->assertSuccessful();

        $this->assertFalse($lama->fresh()->isSuperAdmin());
        $this->assertTrue($baru->fresh()->isSuperAdmin());
        $this->assertSame(1, User::where('super_admin_slot', 1)->count());
    }

    public function test_database_menolak_dua_super_admin(): void
    {
        User::factory()->superAdmin()->create();

        $this->expectException(QueryException::class);

        User::factory()->create()->forceFill(['super_admin_slot' => 1])->save();
    }

    public function test_super_admin_slot_tidak_bisa_diisi_lewat_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Penyusup',
            'username' => 'penyusup',
            'password' => 'rahasia-123',
            'super_admin_slot' => 1,
        ]);

        $this->assertFalse($user->fresh()->isSuperAdmin());
        $this->assertArrayNotHasKey('super_admin_slot', $user->toArray());
    }

    public function test_input_tidak_valid_ditolak(): void
    {
        $this->artisan('saya:super-admin')
            ->expectsQuestion('Username super-admin', 'nama dengan spasi')
            ->expectsQuestion('Nama lengkap', 'Operator')
            ->expectsQuestion('Email (boleh kosong)', 'bukan-email')
            ->expectsQuestion('Password', 'pendek')
            ->expectsQuestion('Ulangi password', 'pendek')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
