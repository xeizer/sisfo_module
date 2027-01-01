{{--
    Kerangka HTML bersama untuk semua layout modul.
    Pemakaian: <x-sisfo.dokumen :title="$title ?? null" class="..."> isi body </x-sisfo.dokumen>
    Halaman tanpa komponen Livewire boleh memakai :livewire="false" agar skripnya tidak dimuat.
    Halaman ber-Livewire otomatis mendapat <x-sisfo.toast /> (notifikasi lewat event "toast")
    dan <x-sisfo.konfirmasi /> (dialog konfirmasi lewat event "konfirmasi").
    judulPenuh mengganti seluruh <title>; slot "kepala" menambah tag di <head> (mis. meta SEO).
--}}
@props(['title' => null, 'livewire' => true, 'judulPenuh' => null])
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $judulPenuh ?? ($title ? $title.' · ' : '').\App\Models\Pengaturan::namaLengkap() }}</title>
        {{ $kepala ?? '' }}

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
        <link rel="icon" type="image/png" href="{{ asset('images/ikon-192.png') }}" sizes="192x192">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
        {{-- Token desain bersama. Ganti warna identitas sekolah cukup di sini (skala utama-50 s.d. utama-950). --}}
        <style type="text/tailwindcss">
            @theme {
                --font-sans: "Plus Jakarta Sans", ui-sans-serif, system-ui, sans-serif;
                --color-utama-50: oklch(96.2% 0.018 272.314);
                --color-utama-100: oklch(93% 0.034 272.788);
                --color-utama-200: oklch(87% 0.065 274.039);
                --color-utama-300: oklch(78.5% 0.115 274.713);
                --color-utama-400: oklch(67.3% 0.182 276.935);
                --color-utama-500: oklch(58.5% 0.233 277.117);
                --color-utama-600: oklch(51.1% 0.262 276.966);
                --color-utama-700: oklch(45.7% 0.24 277.023);
                --color-utama-800: oklch(39.8% 0.195 277.366);
                --color-utama-900: oklch(35.9% 0.144 278.697);
                --color-utama-950: oklch(25.7% 0.09 281.288);
            }
        </style>
        <style>[x-cloak] { display: none !important; }</style>

        @if ($livewire)
            @livewireStyles
        @endif
    </head>
    <body {{ $attributes->class('min-h-screen bg-slate-100 text-slate-800 antialiased') }}>
        {{ $slot }}

        @if ($livewire)
            <x-sisfo.toast />
            <x-sisfo.konfirmasi />
            @livewireScripts
        @endif
    </body>
</html>
