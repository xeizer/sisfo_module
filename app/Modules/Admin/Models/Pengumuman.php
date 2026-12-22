<?php

namespace App\Modules\Admin\Models;

use App\Models\User;
use Database\Factories\Admin\PengumumanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Pengumuman sekolah. Dikelola di Admin (menu Informasi Sekolah), ditampilkan modul Home.
 * Status dihitung dari terbit_pada dan berakhir_pada; pengumuman penting tampil paling atas dan di pita beranda.
 */
#[Table(name: 'admin_pengumuman')]
#[Fillable(['judul', 'slug', 'isi', 'lampiran', 'penting', 'terbit_pada', 'berakhir_pada', 'penulis_id'])]
#[UseFactory(PengumumanFactory::class)]
class Pengumuman extends Model
{
    /** @use HasFactory<PengumumanFactory> */
    use HasFactory;

    public const string DRAF = 'draf';

    public const string TERJADWAL = 'terjadwal';

    public const string TERBIT = 'terbit';

    public const string BERAKHIR = 'berakhir';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'penting' => 'boolean',
            'terbit_pada' => 'datetime',
            'berakhir_pada' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penulis_id');
    }

    /**
     * Sudah terbit (termasuk yang sudah berakhir). Dipakai untuk halaman detail.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function terbit(Builder $query): void
    {
        $query->whereNotNull('terbit_pada')->where('terbit_pada', '<=', now());
    }

    /**
     * Sudah terbit dan belum berakhir. Dipakai untuk daftar, beranda, dan pita.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function berlaku(Builder $query): void
    {
        $query->terbit()->where(fn (Builder $query) => $query->whereNull('berakhir_pada')->orWhere('berakhir_pada', '>', now()));
    }

    public function status(): string
    {
        return match (true) {
            $this->terbit_pada === null => self::DRAF,
            $this->terbit_pada->isFuture() => self::TERJADWAL,
            $this->sudahBerakhir() => self::BERAKHIR,
            default => self::TERBIT,
        };
    }

    public function sudahBerakhir(): bool
    {
        return $this->berakhir_pada !== null && $this->berakhir_pada->isPast();
    }

    public function isiHtml(): string
    {
        return Berita::markdownAman($this->isi);
    }

    public function urlLampiran(): ?string
    {
        return filled($this->lampiran) ? asset('storage/'.$this->lampiran) : null;
    }

    /**
     * Jenis lampiran untuk label (PDF, JPG, PNG) dari ekstensi berkas yang dibuat server.
     */
    public function jenisLampiran(): ?string
    {
        return filled($this->lampiran) ? Str::upper(pathinfo($this->lampiran, PATHINFO_EXTENSION)) : null;
    }

    /**
     * Slug unik dari judul; bila sudah dipakai, ditambah -2, -3, dan seterusnya.
     */
    public static function slugUnik(string $judul, ?int $kecualiId = null): string
    {
        $dasar = Str::limit(Str::slug($judul), 200, '') ?: 'pengumuman';
        $slug = $dasar;

        for ($nomor = 2; static::query()->where('slug', $slug)->when($kecualiId, fn (Builder $query) => $query->whereKeyNot($kecualiId))->exists(); $nomor++) {
            $slug = $dasar.'-'.$nomor;
        }

        return $slug;
    }
}
