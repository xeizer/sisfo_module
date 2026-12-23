{{-- Kop surat: logo kiri, empat baris teks, logo kanan, garis ganda. Gambar logo didefinisikan sekali di CSS kerangka agar tidak terulang per halaman. --}}
<table class="kop">
    <tr>
        <td style="width: 2.4cm">
            @if ($kop['logoKiri'])
                <div class="logo logo-kiri"></div>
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
                <div class="logo logo-kanan"></div>
            @endif
        </td>
    </tr>
</table>
