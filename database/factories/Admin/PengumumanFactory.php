<?php

namespace Database\Factories\Admin;

use App\Modules\Admin\Models\Pengumuman;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Pengumuman>
 */
class PengumumanFactory extends Factory
{
    /**
     * Bawaan: pengumuman biasa yang sudah terbit dan masih berlaku.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $judul = fake()->unique()->sentence(5);

        return [
            'judul' => $judul,
            'slug' => Str::slug($judul),
            'isi' => fake()->paragraphs(2, true),
            'lampiran' => null,
            'penting' => false,
            'terbit_pada' => now()->subDays(fake()->numberBetween(1, 30)),
            'berakhir_pada' => null,
            'penulis_id' => null,
        ];
    }

    public function penting(): static
    {
        return $this->state(['penting' => true]);
    }

    public function draf(): static
    {
        return $this->state(['terbit_pada' => null]);
    }

    public function terjadwal(): static
    {
        return $this->state(['terbit_pada' => now()->addDays(3)]);
    }

    public function berakhir(): static
    {
        return $this->state(['berakhir_pada' => now()->subDay()]);
    }
}
