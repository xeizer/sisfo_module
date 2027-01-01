<?php

namespace Database\Factories\Sarpras;

use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\StatusUnit;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'barang_id' => Barang::factory(),
            'kode_inventaris' => fake()->unique()->numerify('UJI-2026-#####'),
            'nomor_register' => null,
            'jumlah' => 1,
            'lokasi_id' => null,
            'kondisi' => KondisiBarang::Baik,
            'status' => StatusUnit::Aktif,
        ];
    }
}
