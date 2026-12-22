<?php

namespace App\Modules\Admin\Enums;

/**
 * Daftar izin (permission spatie) milik modul Admin.
 * Dibuat di database lewat migration modul Admin.
 * Label dan keterangan dipakai halaman Hak Akses (didaftarkan di config sisfo.izin).
 */
enum IzinAdmin: string
{
    case AksesAdmin = 'admin.akses';
    case LihatPengguna = 'admin.pengguna.lihat';
    case KelolaPengguna = 'admin.pengguna.kelola';
    case BuatAkun = 'admin.akun.buat';
    case KelolaPengaturan = 'admin.pengaturan.kelola';
    case SinkronDapodik = 'admin.sinkron';
    case LihatMaster = 'admin.master.lihat';
    case KelolaMaster = 'admin.master.kelola';
    case KelolaHakAkses = 'admin.hak-akses.kelola';
    case KelolaProfil = 'admin.profil.kelola';
    case KelolaBerita = 'admin.berita.kelola';
    case KelolaPengumuman = 'admin.pengumuman.kelola';

    public function label(): string
    {
        return match ($this) {
            self::AksesAdmin => 'Masuk ke Admin Area',
            self::LihatPengguna => 'Lihat daftar pengguna',
            self::KelolaPengguna => 'Kelola pengguna',
            self::BuatAkun => 'Buat akun GTK dan siswa',
            self::KelolaPengaturan => 'Kelola pengaturan',
            self::SinkronDapodik => 'Jalankan sinkron Dapodik',
            self::LihatMaster => 'Lihat Data Master',
            self::KelolaMaster => 'Kelola Data Master',
            self::KelolaHakAkses => 'Kelola hak akses',
            self::KelolaProfil => 'Kelola profil sekolah',
            self::KelolaBerita => 'Kelola berita',
            self::KelolaPengumuman => 'Kelola pengumuman',
        };
    }

    public function keterangan(): string
    {
        return match ($this) {
            self::AksesAdmin => 'Wajib untuk membuka admin.*. Tanpa izin ini, izin Admin lain tidak bisa dipakai.',
            self::LihatPengguna => 'Melihat daftar akun (super-admin tidak pernah tampil).',
            self::KelolaPengguna => 'Aktif/nonaktifkan akun dan reset password, kecuali akun admin.',
            self::BuatAkun => 'Membuat akun dari data Master GTK dan siswa, termasuk massal.',
            self::KelolaPengaturan => 'Identitas aplikasi, logo, koneksi dan token Dapodik, semester aktif.',
            self::SinkronDapodik => 'Menjalankan sinkron data Master dari Dapodik, termasuk mengabaikan rem pengaman.',
            self::LihatMaster => 'Melihat data siswa, GTK, rombel, dan jurusan, termasuk data pribadi.',
            self::KelolaMaster => 'Mengubah gelar GTK dan kelompok jurusan.',
            self::KelolaHakAkses => 'Membuat role, mengatur izin, dan anggota role. Pemegangnya bisa memberi dirinya izin apa saja.',
            self::KelolaProfil => 'Mengubah isi halaman publik sekolah: tagline, sambutan, visi misi, program keahlian, foto, media sosial.',
            self::KelolaBerita => 'Menulis, menerbitkan, mengubah, dan menghapus berita di halaman publik.',
            self::KelolaPengumuman => 'Menulis, menerbitkan, mengubah, dan menghapus pengumuman di halaman publik, termasuk lampirannya.',
        };
    }

    /**
     * Izin yang berisiko tinggi bila diberikan ke orang yang salah.
     */
    public function sensitif(): bool
    {
        return in_array($this, [self::KelolaPengguna, self::KelolaPengaturan, self::KelolaHakAkses], true);
    }
}
