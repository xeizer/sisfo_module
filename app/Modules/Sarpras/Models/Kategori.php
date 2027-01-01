<?php

namespace App\Modules\Sarpras\Models;

use Database\Factories\Sarpras\KategoriFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Kategori barang Sarpras (boleh lebih dari satu per barang).
 */
#[Table(name: 'sarpras_kategori')]
#[Fillable(['nama', 'kelompok_jurusan', 'tampil_beranda', 'aktif', 'urutan'])]
#[UseFactory(KategoriFactory::class)]
class Kategori extends Model
{
    /** @use HasFactory<KategoriFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tampil_beranda' => 'boolean',
            'aktif' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<Barang, $this>
     */
    public function barang(): BelongsToMany
    {
        return $this->belongsToMany(Barang::class, 'sarpras_barang_kategori', 'kategori_id', 'barang_id');
    }
}
