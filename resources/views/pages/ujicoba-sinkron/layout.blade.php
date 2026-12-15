<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $title ?? 'Uji Coba Sinkron Dapodik' }}</title>

        <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>

        @livewireStyles
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-800 antialiased">
        {{ $slot }}

        @livewireScripts
    </body>
</html>
