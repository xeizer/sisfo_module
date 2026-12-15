<?php

namespace Database\Factories\Master;

use App\Modules\Master\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Semester>
 */
class SemesterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tahun = fake()->unique()->numberBetween(2000, 2099);

        return [
            'semester_id' => $tahun.'1',
            'tahun_ajaran' => $tahun.'/'.($tahun + 1),
            'semester' => 1,
            'aktif' => false,
        ];
    }

    /**
     * Tandai semester sebagai semester aktif.
     */
    public function aktif(): static
    {
        return $this->state(fn (array $attributes): array => [
            'aktif' => true,
        ]);
    }
}
