<?php

namespace App\Modules\Master\Models;

use Database\Factories\Master\RombelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rombongan belajar hasil sinkron getRombonganBelajar (hanya kelas dan ekskul).
 */
#[Table(name: 'master_rombel', key: 'rombongan_belajar_id', keyType: 'string', incrementing: false)]
#[Fillable([
    'rombongan_belajar_id', 'semester_id', 'nama', 'jenis_rombel', 'jenis_rombel_str',
    'tingkat', 'jurusan_id', 'kurikulum', 'ruang', 'ptk_id', 'nama_ekskul', 'aktif',
    'terakhir_sync_at',
])]
#[UseFactory(RombelFactory::class)]
class Rombel extends Model
{
    /** @use HasFactory<RombelFactory> */
    use HasFactory;

    /**
     * Kode jenis_rombel Dapodik untuk kelas reguler.
     */
    public const string JENIS_KELAS = '1';

    /**
     * Kode jenis_rombel Dapodik untuk ekstrakurikuler.
     */
    public const string JENIS_EKSKUL = '51';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
            'aktif' => 'boolean',
            'terakhir_sync_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Semester, $this>
     */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id', 'semester_id');
    }

    /**
     * @return BelongsTo<Jurusan, $this>
     */
    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class, 'jurusan_id', 'jurusan_id');
    }

    /**
     * Wali kelas (untuk kelas) atau pembina (untuk ekskul).
     *
     * @return BelongsTo<Gtk, $this>
     */
    public function wali(): BelongsTo
    {
        return $this->belongsTo(Gtk::class, 'ptk_id', 'ptk_id');
    }

    /**
     * Siswa anggota rombel. Hanya untuk dibaca; penulisan lewat AnggotaRombel.
     *
     * @return BelongsToMany<Siswa, $this>
     */
    public function siswa(): BelongsToMany
    {
        return $this->belongsToMany(Siswa::class, 'master_anggota_rombel', 'rombongan_belajar_id', 'peserta_didik_id')
            ->withTimestamps();
    }

    /**
     * @return HasMany<AnggotaRombel, $this>
     */
    public function anggotaRombel(): HasMany
    {
        return $this->hasMany(AnggotaRombel::class, 'rombongan_belajar_id', 'rombongan_belajar_id');
    }

    /**
     * Hanya rombel yang masih ada di Dapodik.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function yangAktif(Builder $query): void
    {
        $query->where('aktif', true);
    }
}
