<?php

namespace Database\Factories\Master;

use App\Modules\Master\Models\Jurusan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Jurusan>
 */
class JurusanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jurusan_id' => fake()->unique()->numerify('########'),
            'nama' => fake()->words(3, true),
            'kelompok' => null,
        ];
    }
}
