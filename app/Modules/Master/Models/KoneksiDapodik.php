<?php

namespace App\Modules\Master\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan koneksi ke Web Service Dapodik.
 * Token disimpan plain sesuai keputusan pemilik project; jangan pernah ditampilkan utuh atau dicatat di log.
 */
#[Table(name: 'master_koneksi_dapodik')]
#[Fillable(['alamat_ip', 'port', 'npsn', 'token'])]
#[Hidden(['token'])]
class KoneksiDapodik extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'port' => 'integer',
        ];
    }
}
