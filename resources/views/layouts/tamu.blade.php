{{-- Kerangka halaman untuk pengunjung yang belum login (misalnya halaman login). --}}
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ isset($title) ? $title.' · ' : '' }}Sisfo SMKN 7 Pontianak</title>

        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

        @livewireStyles
    </head>
    <body class="flex min-h-screen items-center justify-center bg-slate-100 px-4 text-slate-800 antialiased">
        <main class="w-full max-w-sm">
            @foreach (['status' => 'border-emerald-200 bg-emerald-50 text-emerald-800', 'peringatan' => 'border-amber-200 bg-amber-50 text-amber-800'] as $kunci => $warna)
                @if (session($kunci))
                    <div class="mb-4 rounded-md border px-4 py-3 text-sm {{ $warna }}" role="status">{{ session($kunci) }}</div>
                @endif
            @endforeach

            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
