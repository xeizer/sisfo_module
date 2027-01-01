<?php

namespace App\Modules\Sarpras\Models;

use App\Models\User;
use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\SumberDana;
use Database\Factories\Sarpras\BarangFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barang Sarpras: satu baris pengadaan (kolom mengikuti Rekap Belanja Modal BOS). Unit fisiknya di relasi unit().
 */
#[Table(name: 'sarpras_barang')]
#[Fillable([
    'nomor_bast', 'tanggal_perolehan', 'penyedia', 'sumber_dana', 'kode_barang', 'nama_barang', 'nama_spesifik',
    'spesifikasi', 'merk', 'warna', 'bahan', 'harga_satuan', 'jumlah', 'satuan', 'jenis', 'pencatatan', 'keterangan', 'dibuat_oleh',
])]
#[UseFactory(BarangFactory::class)]
class Barang extends Model
{
    /** @use HasFactory<BarangFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_perolehan' => 'date',
            'sumber_dana' => SumberDana::class,
            'harga_satuan' => 'integer',
            'jumlah' => 'integer',
            'jenis' => JenisBarang::class,
            'pencatatan' => CaraPencatatan::class,
        ];
    }

    /**
     * Nama tampilan: nama spesifik bila ada, selain itu nama barang.
     *
     * @return Attribute<string, never>
     */
    protected function namaTampil(): Attribute
    {
        return Attribute::get(fn (): string => filled($this->nama_spesifik) ? $this->nama_spesifik : $this->nama_barang);
    }

    /**
     * Total harga perolehan (harga satuan × jumlah) dalam rupiah.
     *
     * @return Attribute<int, never>
     */
    protected function totalHarga(): Attribute
    {
        return Attribute::get(fn (): int => $this->harga_satuan * $this->jumlah);
    }

    /**
     * @return BelongsToMany<Kategori, $this>
     */
    public function kategori(): BelongsToMany
    {
        return $this->belongsToMany(Kategori::class, 'sarpras_barang_kategori', 'barang_id', 'kategori_id')->orderBy('urutan')->orderBy('nama');
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function unit(): HasMany
    {
        return $this->hasMany(Unit::class, 'barang_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
