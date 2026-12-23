@extends('administrasi::pdf.kerangka')

@section('judul', 'Buku Piket Sekolah')

@section('gaya')
    body { font-size: 8pt; }
    table.g td, table.g th { padding: 0 3px; }
    td.paraf { vertical-align: top; text-align: center; font-size: 8.5pt; line-height: 1.35; }
    td.paraf img.scan { height: 1.2cm; }
@endsection

@section('isi')
    <h1 style="margin: 2px 0">BUKU PIKET SEKOLAH</h1>
    <p style="margin: 0 0 4px"><b>Hari/Tanggal : ....................................</b></p>

    <table class="g">
        <colgroup>
            <col style="width: 0.8cm"><col style="width: 0.7cm"><col style="width: 1.3cm"><col style="width: 0.6cm">
            @for ($jam = 1; $jam <= 11; $jam++)
                <col style="width: 0.8cm">
            @endfor
            <col>
            <col style="width: 4.2cm">
        </colgroup>
        <tr>
            <th rowspan="2">NO</th>
            <th rowspan="2" colspan="3">KELAS</th>
            <th colspan="11">JAM PELAJARAN</th>
            <th rowspan="2">KETERANGAN</th>
            <th rowspan="2">PARAF GURU PIKET</th>
        </tr>
        <tr>
            @for ($jam = 1; $jam <= 11; $jam++)
                <td class="c">{{ $jam }}</td>
            @endfor
        </tr>
        @forelse ($rombel as $nomor => [$tingkat, $jurusan, $huruf])
            <tr style="height: 0.42cm">
                <td class="c">{{ $nomor + 1 }}</td>
                <td>{{ $tingkat }}</td>
                <td>{{ $jurusan }}</td>
                <td class="c">{{ $huruf }}</td>
                @for ($jam = 1; $jam <= 12; $jam++)
                    <td></td>
                @endfor
                @if ($loop->first)
                    <td class="paraf" rowspan="{{ count($rombel) }}">
                        @foreach (['GURU PIKET 1', 'GURU PIKET 2', 'GURU PIKET 3', 'GURU PIKET 4'] as $guruPiket)
                            <br>{{ $guruPiket }}<br><br><br>.....................<br>
                        @endforeach
                        <br>{{ strtoupper($pejabat['koordinator-piket']['jabatan']) }}
                        @include('administrasi::pdf._pejabat', ['p' => $pejabat['koordinator-piket']])
                        <br><br>MENGETAHUI<br>{{ strtoupper($pejabat['waka-kurikulum']['jabatan']) }}
                        @include('administrasi::pdf._pejabat', ['p' => $pejabat['waka-kurikulum']])
                    </td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="17" class="c">Belum ada rombel kelas pada semester aktif.</td>
            </tr>
        @endforelse
    </table>
@endsection
