<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Siswa;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Akun milik GTK. Username = NIP.
     */
    public function gtk(?Gtk $gtk = null): static
    {
        return $this->state(function (array $attributes) use ($gtk): array {
            $gtk ??= Gtk::factory()->create();

            return [
                'name' => $gtk->nama,
                'username' => $gtk->nip,
                'email' => $gtk->email,
                'ptk_id' => $gtk->ptk_id,
            ];
        });
    }

    /**
     * Akun milik siswa. Username = NISN, email kosong.
     */
    public function siswa(?Siswa $siswa = null): static
    {
        return $this->state(function (array $attributes) use ($siswa): array {
            $siswa ??= Siswa::factory()->create();

            return [
                'name' => $siswa->nama,
                'username' => $siswa->nisn,
                'email' => null,
                'peserta_didik_id' => $siswa->peserta_didik_id,
            ];
        });
    }

    /**
     * Akun yang wajib mengganti password saat login.
     */
    public function wajibGantiPassword(): static
    {
        return $this->state(fn (array $attributes): array => [
            'wajib_ganti_password' => true,
        ]);
    }

    /**
     * Jadikan akun sebagai super-admin tunggal.
     */
    public function superAdmin(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->forceFill(['super_admin_slot' => 1])->save();
        });
    }
}
