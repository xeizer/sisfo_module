{{-- Notifikasi flash bersama: session 'status' (berhasil) dan 'peringatan'. --}}
@foreach (['status' => 'border-emerald-200 bg-emerald-50 text-emerald-800', 'peringatan' => 'border-amber-200 bg-amber-50 text-amber-800'] as $kunci => $warna)
    @if (session($kunci))
        <div {{ $attributes->class(['mb-4 rounded-md border px-4 py-3 text-sm', $warna]) }} role="status">{{ session($kunci) }}</div>
    @endif
@endforeach
