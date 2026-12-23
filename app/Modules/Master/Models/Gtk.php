<?php

namespace App\Modules\Master\Models;

use Database\Factories\Master\GtkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Guru dan tenaga kependidikan hasil sinkron getGtk + getPengguna.
 * Kolom gelar_depan, gelar_belakang, dan kode_guru diisi lokal dan tidak ditimpa sync.
 */
#[Table(name: 'master_gtk', key: 'ptk_id', keyType: 'string', incrementing: false)]
#[Fillable([
    'ptk_id', 'ptk_terdaftar_id', 'nama', 'gelar_depan', 'gelar_belakang', 'kode_guru', 'nik', 'nip',
    'nuptk', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'agama', 'jenis_ptk',
    'jabatan_ptk', 'status_kepegawaian', 'pangkat_golongan', 'pendidikan_terakhir',
    'bidang_studi_terakhir', 'ptk_induk', 'tanggal_surat_tugas', 'email', 'email_alternatif',
    'no_hp', 'aktif', 'terakhir_sync_at',
])]
#[Hidden(['nik'])]
#[UseFactory(GtkFactory::class)]
class Gtk extends Model
{
    /** @use HasFactory<GtkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'tanggal_surat_tugas' => 'date',
            'ptk_induk' => 'boolean',
            'aktif' => 'boolean',
            'terakhir_sync_at' => 'datetime',
        ];
    }

    /**
     * Rombel yang diwalikan atau dibina GTK ini.
     *
     * @return HasMany<Rombel, $this>
     */
    public function rombel(): HasMany
    {
        return $this->hasMany(Rombel::class, 'ptk_id', 'ptk_id');
    }

    /**
     * Hanya GTK yang masih ada di Dapodik.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function yangAktif(Builder $query): void
    {
        $query->where('aktif', true);
    }

    /**
     * Nama dengan gelar lokal. Bila gelar lokal diisi, gelar bawaan Dapodik
     * (teks setelah koma pertama) dibuang supaya tidak dobel.
     *
     * @return Attribute<string, never>
     */
    protected function namaLengkap(): Attribute
    {
        return Attribute::get(function (): string {
            $gelarDepan = trim((string) $this->gelar_depan);
            $gelarBelakang = trim((string) $this->gelar_belakang);

            if ($gelarDepan === '' && $gelarBelakang === '') {
                return (string) $this->nama;
            }

            $nama = trim(explode(',', (string) $this->nama, 2)[0]);

            return trim($gelarDepan.' '.$nama).($gelarBelakang !== '' ? ', '.$gelarBelakang : '');
        });
    }
}
