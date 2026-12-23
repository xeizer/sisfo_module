<?php

namespace Database\Factories\Administrasi;

use App\Modules\Administrasi\Enums\JenisAgenda;
use App\Modules\Administrasi\Models\Kalender;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kalender>
 */
class KalenderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $mulai = fake()->dateTimeBetween('2027-01-01', '2027-06-30');

        return [
            'judul' => fake()->sentence(3),
            'jenis' => JenisAgenda::Kegiatan,
            'mulai' => $mulai,
            'selesai' => $mulai,
            'keterangan' => null,
        ];
    }

    /**
     * Agenda libur pada rentang tanggal (Y-m-d).
     */
    public function libur(string $mulai, ?string $selesai = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'jenis' => JenisAgenda::Libur,
            'mulai' => $mulai,
            'selesai' => $selesai ?? $mulai,
        ]);
    }

    public function ujian(): static
    {
        return $this->state(fn (array $attributes): array => ['jenis' => JenisAgenda::Ujian]);
    }

    public function kegiatan(): static
    {
        return $this->state(fn (array $attributes): array => ['jenis' => JenisAgenda::Kegiatan]);
    }
}
