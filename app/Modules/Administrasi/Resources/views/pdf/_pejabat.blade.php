{{--
    Blok nama pejabat: scan tanda tangan (opsional, base64), nama tebal, dan NIP.
    Jabatan tanpa GTK dicetak sebagai titik-titik untuk diisi tangan.
--}}
@if ($p['scan'])
    <img class="scan" src="{{ $p['scan'] }}" alt="">
@else
    <br><br><br>
@endif
@if ($p['nama'])
    <b>{{ $p['nama'] }}</b><br>
    NIP {{ $p['nip'] ?: '-' }}
@else
    <span class="titik">..................................</span><br>
    NIP <span class="titik">.............................</span>
@endif
