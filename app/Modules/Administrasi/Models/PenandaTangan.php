<?php

namespace App\Modules\Administrasi\Models;

use App\Modules\Administrasi\Enums\GolonganJabatan;
use App\Modules\Master\Models\Gtk;
use Database\Factories\Administrasi\PenandaTanganFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pejabat sekolah / penanda tangan dokumen (jabatan → GTK). Golongan menentukan urutan di daftar hadir. Nama, gelar, dan NIP selalu dibaca dari Master.
 * ttd_scan adalah jalur berkas di disk privat (local), tidak pernah punya URL publik.
 */
#[Table(name: 'administrasi_penanda_tangan')]
#[Fillable(['kode', 'jabatan', 'golongan', 'ptk_id', 'ttd_scan', 'urutan'])]
#[UseFactory(PenandaTanganFactory::class)]
class PenandaTangan extends Model
{
    /** @use HasFactory<PenandaTanganFactory> */
    use HasFactory;

    public const string DISK_SCAN = 'local';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'golongan' => GolonganJabatan::class,
        ];
    }

    /**
     * @return BelongsTo<Gtk, $this>
     */
    public function gtk(): BelongsTo
    {
        return $this->belongsTo(Gtk::class, 'ptk_id', 'ptk_id');
    }
}
