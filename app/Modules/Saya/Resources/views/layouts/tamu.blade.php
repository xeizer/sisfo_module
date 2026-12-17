{{-- Layout modul Saya untuk pengunjung yang belum login (halaman login). --}}
<x-sisfo.dokumen :title="$title ?? null" class="flex items-center justify-center px-4">
    <main class="w-full max-w-sm">
        <x-sisfo.notifikasi />

        {{ $slot }}
    </main>
</x-sisfo.dokumen>
