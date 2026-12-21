<?php

namespace App\Modules\Admin\Enums;

/**
 * Role sistem (spatie). Dibuat lewat migration modul Admin, nama tetap dan tidak bisa
 * dihapus dari halaman Hak Akses, sehingga modul lain boleh mengandalkannya.
 * Izinnya diatur super-admin di halaman Hak Akses.
 * Super-admin bukan role: ditandai lewat kolom users.super_admin_slot.
 */
enum Peran: string
{
    case Admin = 'admin';
    case KepalaSekolah = 'kepala-sekolah';
    case WakaKurikulum = 'waka-kurikulum';
    case WakaKesiswaan = 'waka-kesiswaan';
    case WakaHumas = 'waka-humas';
    case WakaSarpras = 'waka-sarpras';
    case Kaprog = 'kaprog';
    case Guru = 'guru';
    case WaliKelas = 'wali-kelas';
    case Bk = 'bk';
    case Piket = 'piket';
    case PembinaEkskul = 'pembina-ekskul';
    case TataUsaha = 'tu';
    case Operator = 'operator';
    case Siswa = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::KepalaSekolah => 'Kepala Sekolah',
            self::WakaKurikulum => 'Waka Kurikulum',
            self::WakaKesiswaan => 'Waka Kesiswaan',
            self::WakaHumas => 'Waka Humas',
            self::WakaSarpras => 'Waka Sarpras',
            self::Kaprog => 'Kaprog / Kepala Jurusan',
            self::Guru => 'Guru',
            self::WaliKelas => 'Wali Kelas',
            self::Bk => 'Guru BK',
            self::Piket => 'Guru Piket',
            self::PembinaEkskul => 'Pembina Ekskul',
            self::TataUsaha => 'Tata Usaha',
            self::Operator => 'Operator Sekolah',
            self::Siswa => 'Siswa',
        };
    }

    /**
     * Cari role sistem dari kode atau labelnya (tanpa membedakan huruf besar-kecil).
     */
    public static function cocokDengan(string $nama): ?self
    {
        $nama = mb_strtolower(trim($nama));

        foreach (self::cases() as $peran) {
            if ($peran->value === $nama || mb_strtolower($peran->label()) === $nama) {
                return $peran;
            }
        }

        return null;
    }
}
