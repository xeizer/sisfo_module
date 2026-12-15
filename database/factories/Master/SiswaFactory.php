<?php

namespace Database\Factories\Master;

use App\Modules\Master\Models\Siswa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Siswa>
 */
class SiswaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'peserta_didik_id' => fake()->uuid(),
            'registrasi_id' => fake()->uuid(),
            'nik' => fake()->numerify('################'),
            'nisn' => fake()->unique()->numerify('##########'),
            'nipd' => fake()->numerify('####'),
            'nama' => fake()->name(),
            'jenis_kelamin' => fake()->randomElement(['L', 'P']),
            'tempat_lahir' => fake()->city(),
            'tanggal_lahir' => fake()->date(),
            'agama' => 'Islam',
            'nama_ibu' => fake()->name('female'),
            'aktif' => true,
        ];
    }
}
