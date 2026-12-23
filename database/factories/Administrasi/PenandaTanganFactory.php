<?php

namespace Database\Factories\Administrasi;

use App\Modules\Administrasi\Enums\GolonganJabatan;
use App\Modules\Administrasi\Models\PenandaTangan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PenandaTangan>
 */
class PenandaTanganFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $jabatan = fake()->unique()->jobTitle();

        return [
            'kode' => Str::slug($jabatan),
            'jabatan' => $jabatan,
            'golongan' => GolonganJabatan::Lainnya,
            'ptk_id' => null,
            'ttd_scan' => null,
            'urutan' => 10,
        ];
    }
}
