<?php

namespace Database\Factories\Master;

use App\Modules\Master\Models\Gtk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gtk>
 */
class GtkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ptk_id' => fake()->uuid(),
            'ptk_terdaftar_id' => fake()->uuid(),
            'nama' => fake()->name(),
            'nik' => fake()->numerify('################'),
            'nip' => fake()->numerify('##################'),
            'nuptk' => fake()->numerify('################'),
            'jenis_kelamin' => fake()->randomElement(['L', 'P']),
            'tempat_lahir' => fake()->city(),
            'tanggal_lahir' => fake()->date(),
            'agama' => 'Islam',
            'jenis_ptk' => 'Guru Mapel',
            'status_kepegawaian' => 'PNS',
            'ptk_induk' => true,
            'email' => fake()->unique()->safeEmail(),
            'aktif' => true,
        ];
    }
}
