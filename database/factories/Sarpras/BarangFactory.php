<?php

namespace Database\Factories\Sarpras;

use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\SumberDana;
use App\Modules\Sarpras\Models\Barang;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Barang>
 */
class BarangFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nomor_bast' => fake()->unique()->numerify('BAST/###/####'),
            'tanggal_perolehan' => fake()->dateTimeBetween('-2 years')->format('Y-m-d'),
            'penyedia' => fake()->company(),
            'sumber_dana' => SumberDana::BosReguler,
            'kode_barang' => null,
            'nama_barang' => fake()->randomElement(['Laptop', 'Printer', 'Kursi', 'Meja', 'Proyektor']),
            'nama_spesifik' => null,
            'harga_satuan' => fake()->numberBetween(100, 10000) * 1000,
            'jumlah' => 1,
            'satuan' => 'Unit',
            'jenis' => JenisBarang::Modal,
            'pencatatan' => CaraPencatatan::PerUnit,
        ];
    }

    /**
     * Barang dicatat kolektif (satu baris unit untuk seluruh jumlah).
     */
    public function kolektif(): static
    {
        return $this->state(fn (): array => ['pencatatan' => CaraPencatatan::Kolektif]);
    }
}
