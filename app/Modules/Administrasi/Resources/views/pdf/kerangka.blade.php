{{--
    Kerangka bersama PDF Administrasi: A4 mendatar, kop surat (logo base64 + teks), lalu isi dokumen.
    Dokumen berhalaman banyak mengisi section kopPerHalaman dan memasang _kop sendiri di tiap halaman.
    Semua gambar wajib base64 karena HTML dirender oleh Cloudflare, bukan oleh server sekolah.
--}}
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <title>@yield('judul')</title>
        <style>
            @page { size: A4 @yield('orientasi', 'landscape'); margin: 1cm 1.3cm; }
            body { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0; color: #000; }
            table.kop { width: 100%; border-collapse: collapse; border-bottom: 4px double #000; margin-bottom: 8px; }
            table.kop td { vertical-align: middle; padding-bottom: 4px; }
            .logo { width: 2.3cm; height: 2.3cm; background: no-repeat center / contain; display: inline-block; }
            @if ($kop['logoKiri']) .logo-kiri { background-image: url('{{ $kop['logoKiri'] }}'); } @endif
            @if ($kop['logoKanan']) .logo-kanan { background-image: url('{{ $kop['logoKanan'] }}'); } @endif
            h1 { text-align: center; font-size: 12pt; margin: 6px 0; }
            table.g { width: 100%; border-collapse: collapse; table-layout: fixed; }
            table.g td, table.g th { border: 1px solid #000; padding: 2px 4px; }
            .c { text-align: center; }
            .titik { white-space: nowrap; }
            td.paraf .titik { font-size: 7.5pt; }
            img.scan { height: 1.6cm; display: block; margin: 0 auto; }
            @yield('gaya')
        </style>
    </head>
    <body>
        @hasSection('kopPerHalaman')
        @else
            @include('administrasi::pdf._kop')
        @endif

        @yield('isi')
    </body>
</html>
