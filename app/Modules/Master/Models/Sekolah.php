<?php

namespace App\Modules\Master\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Identitas sekolah hasil sinkron getSekolah.
 */
#[Table(name: 'master_sekolah', key: 'sekolah_id', keyType: 'string', incrementing: false)]
#[Fillable([
    'sekolah_id', 'npsn', 'nss', 'nama', 'bentuk_pendidikan', 'status_sekolah',
    'alamat_jalan', 'rt', 'rw', 'dusun', 'desa_kelurahan', 'kecamatan', 'kabupaten_kota',
    'provinsi', 'kode_wilayah', 'kode_pos', 'nomor_telepon', 'nomor_fax', 'email',
    'website', 'lintang', 'bujur', 'terakhir_sync_at',
])]
class Sekolah extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'terakhir_sync_at' => 'datetime',
        ];
    }
}
