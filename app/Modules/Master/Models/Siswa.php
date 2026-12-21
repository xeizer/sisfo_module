<?php

namespace App\Modules\Master\Models;

use Database\Factories\Master\SiswaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Peserta didik hasil sinkron getPesertaDidik.
 */
#[Table(name: 'master_siswa', key: 'peserta_didik_id', keyType: 'string', incrementing: false)]
#[Fillable([
    'peserta_didik_id', 'registrasi_id', 'nik', 'nisn', 'nipd', 'nama', 'jenis_kelamin',
    'tempat_lahir', 'tanggal_lahir', 'agama', 'tanggal_masuk_sekolah', 'jenis_pendaftaran',
    'sekolah_asal', 'alamat_jalan', 'nomor_telepon_rumah', 'nomor_telepon_seluler', 'email',
    'nama_ayah', 'pekerjaan_ayah', 'nama_ibu', 'pekerjaan_ibu', 'nama_wali', 'pekerjaan_wali',
    'anak_keberapa', 'tinggi_badan', 'berat_badan', 'kebutuhan_khusus', 'aktif',
    'terakhir_sync_at',
])]
#[Hidden(['nik'])]
#[UseFactory(SiswaFactory::class)]
class Siswa extends Model
{
    /** @use HasFactory<SiswaFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'tanggal_masuk_sekolah' => 'date',
            'anak_keberapa' => 'integer',
            'tinggi_badan' => 'integer',
            'berat_badan' => 'integer',
            'aktif' => 'boolean',
            'terakhir_sync_at' => 'datetime',
        ];
    }

    /**
     * Rombel (kelas dan ekskul) yang diikuti siswa. Hanya untuk dibaca;
     * penulisan keanggotaan lewat model AnggotaRombel.
     *
     * @return BelongsToMany<Rombel, $this>
     */
    public function rombel(): BelongsToMany
    {
        return $this->belongsToMany(Rombel::class, 'master_anggota_rombel', 'peserta_didik_id', 'rombongan_belajar_id')
            ->withTimestamps();
    }

    /**
     * @return HasMany<AnggotaRombel, $this>
     */
    public function anggotaRombel(): HasMany
    {
        return $this->hasMany(AnggotaRombel::class, 'peserta_didik_id', 'peserta_didik_id');
    }

    /**
     * Hanya siswa yang masih ada di Dapodik.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function yangAktif(Builder $query): void
    {
        $query->where('aktif', true);
    }
}
