{{-- Pita judul halaman dalam (berita, pengumuman). $label (breadcrumb), $judulHalaman, $sub. --}}
<section class="bg-gradient-to-br from-utama-950 via-utama-800 to-utama-600">
    <div class="mx-auto max-w-6xl px-4 py-14">
        <nav class="text-xs text-utama-200" aria-label="Breadcrumb"><a href="{{ route('home') }}" class="hover:text-white">Beranda</a> / <span class="text-white">{{ $label }}</span></nav>
        <h1 class="mt-3 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">{{ $judulHalaman }}</h1>
        <p class="mt-2 text-utama-100">{{ $sub }}</p>
    </div>
</section>
