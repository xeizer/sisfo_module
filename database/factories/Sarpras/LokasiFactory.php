<?php

namespace Database\Factories\Sarpras;

use App\Modules\Sarpras\Enums\JenisLokasi;
use App\Modules\Sarpras\Models\Lokasi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lokasi>
 */
class LokasiFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => 'Ruang '.fake()->unique()->numberBetween(1, 9999),
            'jenis' => JenisLokasi::Kelas,
            'kelompok_jurusan' => null,
            'aktif' => true,
        ];
    }
}
