<?php

namespace Database\Factories\Sarpras;

use App\Modules\Sarpras\Models\Kategori;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kategori>
 */
class KategoriFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->words(2, true),
            'kelompok_jurusan' => null,
            'tampil_beranda' => false,
            'aktif' => true,
            'urutan' => 0,
        ];
    }
}
