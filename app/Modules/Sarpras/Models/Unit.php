<?php

namespace App\Modules\Sarpras\Models;

use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\StatusUnit;
use Database\Factories\Sarpras\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Unit fisik barang dengan kode inventaris sendiri (per unit: jumlah 1; kolektif: jumlah = seluruh pengadaan).
 */
#[Table(name: 'sarpras_unit')]
#[Fillable(['barang_id', 'kode_inventaris', 'nomor_register', 'jumlah', 'lokasi_id', 'kondisi', 'status', 'nomor_seri', 'keterangan'])]
#[UseFactory(UnitFactory::class)]
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nomor_register' => 'integer',
            'jumlah' => 'integer',
            'kondisi' => KondisiBarang::class,
            'status' => StatusUnit::class,
        ];
    }

    /**
     * Unit yang belum dihapuskan.
     */
    #[Scope]
    protected function yangAktif(Builder $query): void
    {
        $query->where('status', StatusUnit::Aktif->value);
    }

    /**
     * Unit "bersih": belum ditempatkan, tanpa nomor seri, masih baik dan aktif. Hanya unit bersih yang boleh dibuang
     * saat jumlah pengadaan dikurangi atau barang dihapus karena salah input.
     */
    public function bersih(): bool
    {
        return $this->lokasi_id === null && blank($this->nomor_seri) && $this->kondisi === KondisiBarang::Baik && $this->status === StatusUnit::Aktif;
    }

    /**
     * @return BelongsTo<Barang, $this>
     */
    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    /**
     * @return BelongsTo<Lokasi, $this>
     */
    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'lokasi_id');
    }
}
