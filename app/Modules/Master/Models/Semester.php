<?php

namespace App\Modules\Master\Models;

use Database\Factories\Master\SemesterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Semester Dapodik, misalnya 20261 = 2026/2027 Ganjil.
 */
#[Table(name: 'master_semester', key: 'semester_id', keyType: 'string', incrementing: false)]
#[Fillable(['semester_id', 'tahun_ajaran', 'semester', 'aktif'])]
#[UseFactory(SemesterFactory::class)]
class Semester extends Model
{
    /** @use HasFactory<SemesterFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Rombel, $this>
     */
    public function rombel(): HasMany
    {
        return $this->hasMany(Rombel::class, 'semester_id', 'semester_id');
    }
}
