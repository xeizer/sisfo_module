<?php

namespace App\Modules\Sarpras\Models;

use App\Modules\Sarpras\Enums\JenisLokasi;
use Database\Factories\Sarpras\LokasiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lokasi penyimpanan barang (lab, ruang kelas, kantor, gudang).
 */
#[Table(name: 'sarpras_lokasi')]
#[Fillable(['nama', 'jenis', 'kelompok_jurusan', 'aktif'])]
#[UseFactory(LokasiFactory::class)]
class Lokasi extends Model
{
    /** @use HasFactory<LokasiFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisLokasi::class,
            'aktif' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function unit(): HasMany
    {
        return $this->hasMany(Unit::class, 'lokasi_id');
    }
}
