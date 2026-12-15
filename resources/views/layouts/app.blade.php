{{-- Kerangka halaman bersama untuk semua modul (pengguna yang sudah login). --}}
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ isset($title) ? $title.' · ' : '' }}Sisfo SMKN 7 Pontianak</title>

        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

        @livewireStyles
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-800 antialiased">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
                <a href="{{ route('saya.profil') }}" class="font-semibold text-slate-900">Sisfo SMKN 7 Pontianak</a>

                @auth
                    <nav class="flex items-center gap-4 text-sm">
                        <span class="hidden text-slate-500 sm:inline">{{ auth()->user()->name }}</span>
                        <a href="{{ route('saya.profil') }}" class="text-slate-700 hover:text-slate-900">Profil</a>
                        <a href="{{ route('saya.ganti-password') }}" class="text-slate-700 hover:text-slate-900">Ganti password</a>
                        <form method="POST" action="{{ route('saya.keluar') }}">
                            @csrf
                            <button type="submit" class="rounded-md border border-slate-300 px-3 py-1 text-slate-700 hover:bg-slate-50">Keluar</button>
                        </form>
                    </nav>
                @endauth
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-6">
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
