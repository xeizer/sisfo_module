{{--
    Kerangka HTML bersama untuk semua layout modul.
    Pemakaian: <x-sisfo.dokumen :title="$title ?? null" class="..."> isi body </x-sisfo.dokumen>
    Halaman tanpa komponen Livewire boleh memakai :livewire="false" agar skripnya tidak dimuat.
--}}
@props(['title' => null, 'livewire' => true])
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $title ? $title.' · ' : '' }}Sisfo SMKN 7 Pontianak</title>

        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

        @if ($livewire)
            @livewireStyles
        @endif
    </head>
    <body {{ $attributes->class('min-h-screen bg-slate-100 text-slate-800 antialiased') }}>
        {{ $slot }}

        @if ($livewire)
            @livewireScripts
        @endif
    </body>
</html>
