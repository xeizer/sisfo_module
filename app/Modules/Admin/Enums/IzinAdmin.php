<?php

namespace App\Modules\Admin\Enums;

/**
 * Daftar izin (permission spatie) milik modul Admin.
 * Dibuat di database lewat migration modul Admin.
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
}
