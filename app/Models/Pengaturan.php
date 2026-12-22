<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan aplikasi (kunci–nilai) yang dibaca semua modul.
 * Seluruh isi di-cache dan cache dibuang setiap kali disimpan.
 */
#[Table(name: 'pengaturan')]
#[Fillable(['kunci', 'nilai'])]
class Pengaturan extends Model
{
    public const string NAMA_APLIKASI = 'nama_aplikasi';

    public const string NAMA_SEKOLAH = 'nama_sekolah';

    public const string LOGO = 'logo';

    /* Profil sekolah untuk halaman publik (modul Home), diisi di Admin → Profil Sekolah. */

    public const string TAGLINE = 'profil.tagline';

    public const string ALAMAT_TAMPILAN = 'profil.alamat_tampilan';

    /** Kontak tampilan; telepon dan email kosong = memakai data Dapodik. */
    public const string TELEPON = 'profil.telepon';

    public const string WHATSAPP = 'profil.whatsapp';

    public const string LABEL_WHATSAPP = 'profil.label_whatsapp';

    public const string EMAIL = 'profil.email';

    /** Lokasi peta: link Google Maps atau koordinat "lintang, bujur"; kosong = koordinat Dapodik. */
    public const string PETA = 'profil.peta';

    public const string FOTO_HERO = 'profil.foto_hero';

    public const string SAMBUTAN = 'profil.sambutan';

    public const string FOTO_KEPSEK = 'profil.foto_kepsek';

    public const string VISI = 'profil.visi';

    public const string MISI = 'profil.misi';

    public const string TUJUAN = 'profil.tujuan';

    /** JSON: kunci program keahlian => {nama, deskripsi, foto, logo}. */
    public const string PROGRAM_KEAHLIAN = 'profil.program_keahlian';

    /** JSON daftar foto galeri: [{foto, keterangan}], urutan = urutan tampil. */
    public const string GALERI = 'profil.galeri';

    public const int BATAS_GALERI = 12;

    /** Tautan media sosial yang didukung: kunci pengaturan => label. */
    public const array MEDIA_SOSIAL = [
        'profil.instagram' => 'Instagram',
        'profil.facebook' => 'Facebook',
        'profil.youtube' => 'YouTube',
        'profil.tiktok' => 'TikTok',
    ];

    private const string KUNCI_CACHE = 'pengaturan';

    /** @var array<string, string> */
    private const array BAWAAN = [
        self::NAMA_APLIKASI => 'Sisfo',
        self::NAMA_SEKOLAH => 'SMKN 7 Pontianak',
    ];

    /**
     * @return array<string, string|null>
     */
    public static function semua(): array
    {
        return Cache::rememberForever(self::KUNCI_CACHE, fn (): array => static::query()->pluck('nilai', 'kunci')->all());
    }

    public static function ambil(string $kunci): ?string
    {
        return filled($nilai = static::semua()[$kunci] ?? null) ? $nilai : (self::BAWAAN[$kunci] ?? null);
    }

    /**
     * Simpan beberapa pengaturan sekaligus. Nilai null/kosong menghapus pengaturan (kembali ke bawaan).
     *
     * @param  array<string, string|null>  $nilai
     */
    public static function simpan(array $nilai): void
    {
        DB::transaction(function () use ($nilai): void {
            foreach ($nilai as $kunci => $isi) {
                if (blank($isi)) {
                    static::query()->where('kunci', $kunci)->delete();
                } else {
                    static::query()->updateOrCreate(['kunci' => $kunci], ['nilai' => $isi]);
                }
            }
        });

        Cache::forget(self::KUNCI_CACHE);
    }

    /**
     * Nama lengkap untuk judul, misalnya "Sisfo SMKN 7 Pontianak".
     */
    public static function namaLengkap(): string
    {
        return static::ambil(self::NAMA_APLIKASI).' '.static::ambil(self::NAMA_SEKOLAH);
    }

    /**
     * URL berkas unggahan (disk public) untuk kunci pengaturan, atau null bila belum diunggah.
     */
    public static function urlBerkas(string $kunci): ?string
    {
        $jalur = static::semua()[$kunci] ?? null;

        return filled($jalur) ? asset('storage/'.$jalur) : null;
    }

    /**
     * URL logo: hasil unggahan (disk public) atau logo bawaan di public/images.
     */
    public static function urlLogo(): string
    {
        $jalur = static::semua()[self::LOGO] ?? null;

        return filled($jalur) ? asset('storage/'.$jalur) : asset('images/logo.png');
    }
}
