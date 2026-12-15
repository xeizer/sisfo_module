<?php

namespace Database\Factories\Master;

use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rombel>
 */
class RombelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rombongan_belajar_id' => fake()->uuid(),
            'semester_id' => Semester::factory(),
            'nama' => 'X '.fake()->lexify('???').' '.fake()->numberBetween(1, 3),
            'jenis_rombel' => Rombel::JENIS_KELAS,
            'jenis_rombel_str' => 'Kelas',
            'tingkat' => 10,
            'jurusan_id' => Jurusan::factory(),
            'ptk_id' => Gtk::factory(),
            'aktif' => true,
        ];
    }

    /**
     * Rombel jenis ekstrakurikuler.
     */
    public function ekskul(): static
    {
        return $this->state(fn (array $attributes): array => [
            'nama' => 'Ekskul '.fake()->word(),
            'jenis_rombel' => Rombel::JENIS_EKSKUL,
            'jenis_rombel_str' => 'Ekstrakurikuler',
            'jurusan_id' => null,
            'nama_ekskul' => fake()->word(),
        ]);
    }
}
