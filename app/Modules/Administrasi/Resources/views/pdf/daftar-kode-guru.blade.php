@extends('administrasi::pdf.kerangka')

@section('judul', 'Daftar Kode Guru')

@section('orientasi', 'portrait')

@section('gaya')
    @page { margin: 1.2cm 1.5cm; }
    body { font-size: 9.5pt; }
    table.g td, table.g th { padding: 4px 6px; }
    table.g thead { display: table-header-group; }
    table.g tr { break-inside: avoid; }
    table.ttd-kode { width: 100%; margin-top: 14px; break-inside: avoid; }
@endsection

@section('isi')
    <h1>DAFTAR KODE GURU</h1>

    <table class="g">
        <colgroup>
            <col style="width: 0.9cm"><col style="width: 1.6cm"><col><col style="width: 4cm"><col style="width: 7cm">
        </colgroup>
        <thead>
            <tr>
                <th>NO</th>
                <th>KODE</th>
                <th>NAMA</th>
                <th>NIP</th>
                <th>JABATAN / MAPEL</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($guru as $nomor => $satu)
                <tr>
                    <td class="c">{{ $nomor + 1 }}</td>
                    <td class="c"><b>{{ $satu['kode'] }}</b></td>
                    <td>{{ $satu['nama'] }}</td>
                    <td>{{ $satu['nip'] ?? '-' }}</td>
                    <td>{{ $satu['jabatan'] ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="c">Belum ada GTK aktif yang memiliki kode guru.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="ttd-kode">
        <tr>
            <td style="width: 55%"></td>
            <td>
                Pontianak, ....................................... 20....<br>Mengetahui<br>{{ $pejabat['waka-kurikulum']['jabatan'] }}
                @include('administrasi::pdf._pejabat', ['p' => $pejabat['waka-kurikulum']])
            </td>
        </tr>
    </table>
@endsection
