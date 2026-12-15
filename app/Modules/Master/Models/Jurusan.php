<?php

namespace App\Modules\Master\Models;

use Database\Factories\Master\JurusanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jurusan Dapodik. Kolom kelompok diisi lokal dan tidak ditimpa sync.
 */
#[Table(name: 'master_jurusan', key: 'jurusan_id', keyType: 'string', incrementing: false)]
#[Fillable(['jurusan_id', 'nama', 'kelompok'])]
#[UseFactory(JurusanFactory::class)]
class Jurusan extends Model
{
    /** @use HasFactory<JurusanFactory> */
    use HasFactory;

    /**
     * @return HasMany<Rombel, $this>
     */
    public function rombel(): HasMany
    {
        return $this->hasMany(Rombel::class, 'jurusan_id', 'jurusan_id');
    }
}
