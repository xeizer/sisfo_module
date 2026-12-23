@extends('administrasi::pdf.kerangka')

@section('judul', 'Daftar Hadir Guru '.$bulan->locale('id')->translatedFormat('F Y'))

@section('kopPerHalaman', '1')

@section('gaya')
    @page { margin: 0.8cm 1cm; }
    body { font-size: 8.5pt; }
    section.halaman + section.halaman { break-before: page; }
    .logo { width: 1.9cm; height: 1.9cm; }
    table.kop { margin-bottom: 4px; }
    .judul-dh { text-align: center; font-weight: bold; font-size: 11pt; margin-top: 4px; }
    .bulan { margin: 6px 0 4px; font-weight: bold; }
    .bulan span { float: right; font-weight: normal; }
    table.g th { font-size: 8pt; }
    th.v { height: 2.4cm; padding: 2px 0; }
    th.v span { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; font-weight: normal; font-size: 7.5pt; }
    tr.orang td { height: 0.75cm; }
    table.ttd-dh { width: 100%; margin-top: 8px; break-inside: avoid; font-size: 9pt; }
@endsection

@section('isi')
    @php
        $namaBulan = mb_strtoupper($bulan->locale('id')->translatedFormat('F Y'));
        $kepala = $pejabat['kepala-sekolah'];
    @endphp
    @foreach ($kelompok as $satu)
        @foreach ($satu['halaman'] as $nomorHalaman => $baris)
            <section class="halaman">
                @include('administrasi::pdf._kop')
                <div class="judul-dh">DAFTAR HADIR {{ $satu['judul'] }} {{ mb_strtoupper((string) \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH)) }}<br>TAHUN PELAJARAN {{ $tahunPelajaran }}</div>
                <div class="bulan">
                    BULAN : {{ $namaBulan }}
                    @if (count($satu['halaman']) > 1)
                        <span>Halaman {{ $nomorHalaman + 1 }} dari {{ count($satu['halaman']) }}</span>
                    @endif
                </div>

                <table class="g">
                    <colgroup>
                        <col style="width: 0.9cm"><col style="width: 6.2cm">
                        @foreach ($hari as $tanggal)
                            <col>
                        @endforeach
                        <col style="width: 1.1cm"><col style="width: 2.4cm">
                    </colgroup>
                    <tr>
                        <th>NO</th>
                        <th>NAMA</th>
                        @foreach ($hari as $tanggal)
                            <th class="v"><span>{{ $tanggal->locale('id')->translatedFormat('l, d-M') }}</span></th>
                        @endforeach
                        <th class="v"><span>Jumlah</span></th>
                        <th>Keterangan</th>
                    </tr>
                    @foreach ($baris as $indeks => $orang)
                        <tr class="orang">
                            <td class="c">{{ $indeks + 1 }}</td>
                            <td>{{ $orang['nama'] }}@if ($orang['nip'])<br>NIP {{ $orang['nip'] }}@endif</td>
                            @foreach ($hari as $tanggal)
                                <td></td>
                            @endforeach
                            <td class="c">{{ count($hari) }}</td>
                            <td></td>
                        </tr>
                    @endforeach
                </table>

                @if ($loop->last)
                    <table class="ttd-dh">
                        <tr>
                            <td style="width: 62%"></td>
                            <td>
                                Pontianak, ....................... 20....<br>MENGETAHUI,<br>KEPALA {{ mb_strtoupper($kop['baris'][1]) }}
                                @include('administrasi::pdf._pejabat', ['p' => $kepala])
                            </td>
                        </tr>
                    </table>
                @endif
            </section>
        @endforeach
    @endforeach
@endsection
