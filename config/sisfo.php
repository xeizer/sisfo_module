<?php

use App\Modules\Admin\Enums\IzinAdmin;

return [

    /*
    |--------------------------------------------------------------------------
    | Domain Utama
    |--------------------------------------------------------------------------
    |
    | Home berada di domain ini, modul lain di subdomainnya
    | (misalnya saya.{domain}). Production: smkn7ptk.sch.id,
    | laptop dev: sisfo.test (lewat /etc/hosts).
    |
    */

    'domain' => env('SISFO_DOMAIN', 'sisfo.test'),

    /*
    |--------------------------------------------------------------------------
    | Proxy Tepercaya
    |--------------------------------------------------------------------------
    |
    | Alamat proxy yang header X-Forwarded-For/Proto/Port-nya dipercaya.
    | Production: cloudflared menembak ke http://15.15.15.102 di VM yang sama,
    | jadi isi SISFO_TRUSTED_PROXIES=15.15.15.102,127.0.0.1. Pisahkan dengan koma.
    |
    */

    'proxy_tepercaya' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SISFO_TRUSTED_PROXIES', '127.0.0.1,::1')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Zona Waktu Tampilan
    |--------------------------------------------------------------------------
    |
    | Waktu disimpan di database dalam zona waktu aplikasi (UTC) dan hanya
    | diubah ke zona waktu ini saat ditampilkan ke pengguna.
    |
    */

    'zona_waktu' => 'Asia/Jakarta',

    /*
    |--------------------------------------------------------------------------
    | Modul yang Sedang Dikembangkan
    |--------------------------------------------------------------------------
    |
    | Subdomain => keterangan. Setiap subdomain di sini menampilkan halaman
    | "Sedang Dalam Pengembangan". Hapus entrinya begitu modulnya dibuat.
    | Subdomain yang sama juga harus didaftarkan di aaPanel dan /etc/hosts.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Daftar Izin per Modul
    |--------------------------------------------------------------------------
    |
    | Nama modul => enum izin (backed enum string dengan method label(),
    | keterangan(), dan sensitif()). Dipakai halaman Hak Akses untuk memberi
    | label. Modul baru cukup menambahkan enum izinnya di sini.
    |
    */

    'izin' => [
        'Admin' => IzinAdmin::class,
    ],

    'modul_segera' => [
        'administrasi' => ['nama' => 'Administrasi', 'deskripsi' => 'Persuratan dan dokumen administrasi sekolah.'],
        'bk' => ['nama' => 'Bimbingan Konseling', 'deskripsi' => 'Catatan kasus dan layanan konseling siswa.'],
        'bkk' => ['nama' => 'Bursa Kerja Khusus', 'deskripsi' => 'Informasi lowongan kerja dan tracer studi alumni.'],
        'pkl' => ['nama' => 'PKL / Magang', 'deskripsi' => 'Penempatan dan monitoring praktik kerja lapangan.'],
        'piket' => ['nama' => 'Piket', 'deskripsi' => 'Jurnal dan catatan guru piket harian.'],
        'presensi' => ['nama' => 'Presensi', 'deskripsi' => 'Kehadiran siswa dan guru.'],
        'kesiswaan' => ['nama' => 'Kesiswaan', 'deskripsi' => 'Tata tertib, pelanggaran, dan prestasi siswa.'],
        'jurusan' => ['nama' => 'Jurusan', 'deskripsi' => 'Informasi dan kegiatan program keahlian.'],
        'sarpras' => ['nama' => 'Sarana Prasarana', 'deskripsi' => 'Inventaris dan peminjaman sarana prasarana.'],
        'spmb' => ['nama' => 'SPMB', 'deskripsi' => 'Sistem penerimaan murid baru.'],
    ],

];
