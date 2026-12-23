{{--
    Kerangka bersama PDF Administrasi: A4 mendatar, kop surat (logo base64 + teks), lalu isi dokumen.
    Semua gambar wajib base64 karena HTML dirender oleh Cloudflare, bukan oleh server sekolah.
--}}
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <title>@yield('judul')</title>
        <style>
            @page { size: A4 landscape; margin: 1cm 1.3cm; }
            body { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0; color: #000; }
            table.kop { width: 100%; border-collapse: collapse; border-bottom: 4px double #000; margin-bottom: 8px; }
            table.kop td { vertical-align: middle; padding-bottom: 4px; }
            table.kop img { height: 2.3cm; }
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
        <table class="kop">
            <tr>
                <td style="width: 2.4cm">
                    @if ($kop['logoKiri'])
                        <img src="{{ $kop['logoKiri'] }}" alt="">
                    @endif
                </td>
                <td style="text-align: center">
                    <div style="font-size: 13pt">{{ $kop['baris'][0] }}</div>
                    <div style="font-size: 18pt; font-weight: bold">{{ $kop['baris'][1] }}</div>
                    <div style="font-size: 10pt">{{ $kop['baris'][2] }}</div>
                    <div style="font-size: 10pt; white-space: pre">{{ $kop['baris'][3] }}</div>
                </td>
                <td style="width: 2.4cm; text-align: right">
                    @if ($kop['logoKanan'])
                        <img src="{{ $kop['logoKanan'] }}" alt="">
                    @endif
                </td>
            </tr>
        </table>

        @yield('isi')
    </body>
</html>
