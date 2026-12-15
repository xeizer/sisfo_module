<?php

namespace App\Modules\Master\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keanggotaan siswa di rombel. Kelas dari getPesertaDidik, ekskul dari getRombonganBelajar.
 */
#[Table(name: 'master_anggota_rombel', key: 'anggota_rombel_id', keyType: 'string', incrementing: false)]
#[Fillable(['anggota_rombel_id', 'rombongan_belajar_id', 'peserta_didik_id'])]
class AnggotaRombel extends Model
{
    /**
     * @return BelongsTo<Rombel, $this>
     */
    public function rombel(): BelongsTo
    {
        return $this->belongsTo(Rombel::class, 'rombongan_belajar_id', 'rombongan_belajar_id');
    }

    /**
     * @return BelongsTo<Siswa, $this>
     */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'peserta_didik_id', 'peserta_didik_id');
    }
}
