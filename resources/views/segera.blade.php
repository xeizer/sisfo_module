{{-- Halaman sementara untuk Home dan subdomain modul yang belum dibuat. --}}
@php
    $daftarModul = config('sisfo.modul_segera', []);
    $modul = $subdomain !== null ? $daftarModul[$subdomain] : null;

    $kataMutiara = collect([
        ['Roma tidak dibangun dalam sehari.', 'Peribahasa'],
        ['Sedikit demi sedikit, lama-lama menjadi bukit.', 'Peribahasa'],
        ['Berakit-rakit ke hulu, berenang-renang ke tepian. Bersakit-sakit dahulu, bersenang-senang kemudian.', 'Pantun lama'],
        ['Di mana ada kemauan, di situ ada jalan.', 'Peribahasa'],
        ['Ing ngarsa sung tuladha, ing madya mangun karsa, tut wuri handayani.', 'Ki Hajar Dewantara'],
        ['Pendidikan adalah senjata paling ampuh yang bisa kamu gunakan untuk mengubah dunia.', 'Nelson Mandela'],
        ['Orang boleh pandai setinggi langit, tapi selama ia tidak menulis, ia akan hilang di dalam masyarakat dan dari sejarah.', 'Pramoedya Ananta Toer'],
    ])->random();
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $modul ? $modul['nama'].' · ' : '' }}Sisfo SMKN 7 Pontianak</title>

        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    </head>
    <body class="flex min-h-screen flex-col bg-slate-100 text-slate-800 antialiased">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
                <a href="{{ route('home') }}" class="font-semibold text-slate-900">Sisfo SMKN 7 Pontianak</a>

                @auth
                    <a href="{{ route('saya.profil') }}" class="text-sm text-slate-700 hover:text-slate-900">{{ auth()->user()->name }}</a>
                @else
                    <a href="{{ route('saya.login') }}" class="rounded-md bg-sky-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-700">Masuk</a>
                @endauth
            </div>
        </header>

        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-12">
            <div class="text-center">
                <span class="inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800">Sedang Dalam Pengembangan</span>

                <h1 class="mt-4 text-2xl font-semibold text-slate-900 sm:text-3xl">
                    {{ $modul['nama'] ?? 'Sistem Informasi SMKN 7 Pontianak' }}
                </h1>

                <p class="mx-auto mt-3 max-w-xl text-slate-600">
                    {{ $modul['deskripsi'] ?? 'Layanan digital sekolah sedang disiapkan. Modul akan dibuka bertahap.' }}
                </p>

                <figure class="mx-auto mt-8 max-w-lg border-l-4 border-sky-300 pl-4 text-left">
                    <blockquote class="italic text-slate-700">&ldquo;{{ $kataMutiara[0] }}&rdquo;</blockquote>
                    <figcaption class="mt-2 text-sm text-slate-500">&mdash; {{ $kataMutiara[1] }}</figcaption>
                </figure>
            </div>

            @if ($modul === null)
                <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($daftarModul as $kode => $item)
                        <li>
                            <a href="{{ route('segera.'.$kode) }}" class="block h-full rounded-xl border border-slate-200 bg-white p-4 shadow-sm hover:border-sky-300">
                                <span class="font-medium text-slate-900">{{ $item['nama'] }}</span>
                                <span class="mt-1 block text-sm text-slate-500">{{ $item['deskripsi'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-8 text-center">
                    <a href="{{ route('home') }}" class="text-sm text-sky-700 hover:underline">&larr; Kembali ke beranda</a>
                </p>
            @endif
        </main>

        <footer class="py-6 text-center text-xs text-slate-500">SMKN 7 Pontianak</footer>
    </body>
</html>
