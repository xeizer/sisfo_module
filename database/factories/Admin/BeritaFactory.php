<?php

namespace Database\Factories\Admin;

use App\Modules\Admin\Models\Berita;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Berita>
 */
class BeritaFactory extends Factory
{
    /**
     * Bawaan: berita yang sudah terbit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $judul = fake()->unique()->sentence(6);

        return [
            'judul' => $judul,
            'slug' => Str::slug($judul),
            'ringkasan' => fake()->sentence(12),
            'isi' => fake()->paragraphs(3, true),
            'foto_sampul' => null,
            'terbit_pada' => now()->subDays(fake()->numberBetween(1, 30)),
            'penulis_id' => null,
        ];
    }

    public function draf(): static
    {
        return $this->state(['terbit_pada' => null]);
    }

    public function terjadwal(): static
    {
        return $this->state(['terbit_pada' => now()->addDays(3)]);
    }
}
