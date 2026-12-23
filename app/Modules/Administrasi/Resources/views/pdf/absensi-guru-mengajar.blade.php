@extends('administrasi::pdf.kerangka')

@section('judul', 'Absensi Guru Mengajar')

@section('isi')
    <h1>ABSENSI GURU MENGAJAR</h1>
    <p style="margin: 4px 0 6px"><b>KELAS : ....................................</b></p>

    <table class="g">
        @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $hari)
            <tr>
                <td rowspan="3" style="width: 2.6cm; vertical-align: top">Hari/Tanggal<br>{{ $hari }}</td>
                <td style="width: 2.6cm">Jam Pelajaran</td>
                @for ($jam = 1; $jam <= 11; $jam++)
                    <td class="c">{{ $jam }}</td>
                @endfor
            </tr>
            <tr style="height: 1cm">
                <td>Tanda Tangan</td>
                @for ($jam = 1; $jam <= 11; $jam++)
                    <td></td>
                @endfor
            </tr>
            <tr>
                <td>Kode Guru</td>
                @for ($jam = 1; $jam <= 11; $jam++)
                    <td></td>
                @endfor
            </tr>
        @endforeach
    </table>

    <table style="width: 100%; margin-top: 10px">
        <tr>
            <td style="width: 30%; vertical-align: top"><br><br>Guru Piket<br><br><br><br>.......................&nbsp;&nbsp;&nbsp;.......................</td>
            <td style="width: 35%; vertical-align: top">
                <br><br>{{ $pejabat['koordinator-piket']['jabatan'] }}
                @include('administrasi::pdf._pejabat', ['p' => $pejabat['koordinator-piket']])
            </td>
            <td style="vertical-align: top">
                Pontianak, ....................................... 20....<br><br>Mengetahui<br>{{ $pejabat['waka-kurikulum']['jabatan'] }}
                @include('administrasi::pdf._pejabat', ['p' => $pejabat['waka-kurikulum']])
            </td>
        </tr>
    </table>
@endsection
