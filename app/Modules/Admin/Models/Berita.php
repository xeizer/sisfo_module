<?php

namespace App\Modules\Admin\Models;

use App\Models\User;
use Database\Factories\Admin\BeritaFactory;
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
 * Berita sekolah. Dikelola di Admin (menu Informasi Sekolah), ditampilkan modul Home.
 * Status dihitung dari terbit_pada: kosong = draf, masa depan = terjadwal, sudah lewat = terbit.
 */
#[Table(name: 'admin_berita')]
#[Fillable(['judul', 'slug', 'ringkasan', 'isi', 'foto_sampul', 'terbit_pada', 'penulis_id'])]
#[UseFactory(BeritaFactory::class)]
class Berita extends Model
{
    /** @use HasFactory<BeritaFactory> */
    use HasFactory;

    public const string DRAF = 'draf';

    public const string TERJADWAL = 'terjadwal';

    public const string TERBIT = 'terbit';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'terbit_pada' => 'datetime',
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
     * Hanya berita yang sudah terbit (bukan draf, bukan terjadwal).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function terbit(Builder $query): void
    {
        $query->whereNotNull('terbit_pada')->where('terbit_pada', '<=', now());
    }

    public function status(): string
    {
        return match (true) {
            $this->terbit_pada === null => self::DRAF,
            $this->terbit_pada->isFuture() => self::TERJADWAL,
            default => self::TERBIT,
        };
    }

    /**
     * Isi Markdown menjadi HTML aman: HTML mentah dibuang dan link berbahaya (javascript: dll.) diblokir.
     */
    public function isiHtml(): string
    {
        return self::markdownAman($this->isi);
    }

    public static function markdownAman(?string $markdown): string
    {
        return Str::markdown((string) $markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);
    }

    public function urlFotoSampul(): ?string
    {
        return filled($this->foto_sampul) ? asset('storage/'.$this->foto_sampul) : null;
    }

    /**
     * Slug unik dari judul; bila sudah dipakai, ditambah -2, -3, dan seterusnya.
     */
    public static function slugUnik(string $judul, ?int $kecualiId = null): string
    {
        $dasar = Str::limit(Str::slug($judul), 200, '') ?: 'berita';
        $slug = $dasar;

        for ($nomor = 2; static::query()->where('slug', $slug)->when($kecualiId, fn (Builder $query) => $query->whereKeyNot($kecualiId))->exists(); $nomor++) {
            $slug = $dasar.'-'.$nomor;
        }

        return $slug;
    }
}
