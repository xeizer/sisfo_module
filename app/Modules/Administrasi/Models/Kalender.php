<?php

namespace App\Modules\Administrasi\Models;

use App\Modules\Administrasi\Enums\JenisAgenda;
use Carbon\CarbonInterface;
use Database\Factories\Administrasi\KalenderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Agenda Kalender Akademik (libur, ujian, kegiatan) dengan rentang tanggal mulai–selesai (inklusif).
 */
#[Table(name: 'administrasi_kalender')]
#[Fillable(['judul', 'jenis', 'mulai', 'selesai', 'keterangan'])]
#[UseFactory(KalenderFactory::class)]
class Kalender extends Model
{
    /** @use HasFactory<KalenderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisAgenda::class,
            'mulai' => 'date',
            'selesai' => 'date',
        ];
    }

    /**
     * Agenda yang bersinggungan dengan rentang tanggal [awal, akhir].
     */
    #[Scope]
    protected function dalamRentang(Builder $query, CarbonInterface $awal, CarbonInterface $akhir): void
    {
        $query->whereDate('mulai', '<=', $akhir->toDateString())->whereDate('selesai', '>=', $awal->toDateString());
    }
}
