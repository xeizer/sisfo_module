{{--
    Layout modul Home (halaman publik): header lengket, isi, dan footer. Tanpa Livewire/Alpine.
    Variabel: $judul (title penuh), $deskripsi (meta), $gambar (URL og:image), $menu (hanya bagian yang tampil), $mediaSosial, $sekolah, $tautanWhatsapp, $labelWhatsapp.
    Opsional: $kanonik (URL kanonik, bawaan beranda), $tipeOg ('website'/'article'), $pita (pengumuman penting untuk pita kuning).
--}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $kanonik ??= route('home');
    $pita ??= null;
@endphp
<x-sisfo.dokumen :judul-penuh="$judul" :livewire="false" class="bg-slate-50 font-sans">
    <x-slot:kepala>
        <meta name="description" content="{{ $deskripsi }}">
        <link rel="canonical" href="{{ $kanonik }}">
        <meta property="og:type" content="{{ $tipeOg ?? 'website' }}">
        <meta property="og:site_name" content="{{ $namaSekolah }}">
        <meta property="og:title" content="{{ $judul }}">
        <meta property="og:description" content="{{ $deskripsi }}">
        <meta property="og:url" content="{{ $kanonik }}">
        <meta property="og:image" content="{{ $gambar }}">
        <meta name="twitter:card" content="summary_large_image">
        <link rel="icon" href="{{ \App\Models\Pengaturan::urlLogo() }}">
        <style>
            html { scroll-behavior: smooth; }
            .muncul { opacity: 0; transform: translateY(16px); transition: opacity .6s ease, transform .6s ease; }
            .muncul.tampil { opacity: 1; transform: none; }
            @media (prefers-reduced-motion: reduce) { .muncul { opacity: 1; transform: none; transition: none; } }
        </style>
        <noscript><style>.muncul { opacity: 1; transform: none; }</style></noscript>
    </x-slot:kepala>

    <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">Lewati ke isi</a>

    @if ($pita)
        <div class="bg-amber-400 text-amber-950">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-2 text-sm">
                <span class="shrink-0 rounded-full bg-amber-950 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-300">Penting</span>
                <a href="{{ route('home.pengumuman.show', $pita->slug) }}" class="truncate font-semibold hover:underline">{{ $pita->judul }}</a>
                <a href="{{ route('home.pengumuman') }}" class="ml-auto hidden shrink-0 text-xs font-semibold underline sm:inline">Semua pengumuman →</a>
            </div>
        </div>
    @endif

    <header class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/90 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3">
                <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="Logo {{ $namaSekolah }}" class="size-11 shrink-0 object-contain">
                <span class="truncate text-base font-extrabold tracking-tight text-slate-900">{{ $namaSekolah }}</span>
            </a>

            <nav class="hidden items-center gap-1 text-sm font-semibold text-slate-600 lg:flex" aria-label="Menu utama">
                @foreach ($menu as $item)
                    <a href="{{ $item['href'] }}" class="rounded-lg px-3 py-2 hover:bg-slate-100 hover:text-slate-900">{{ $item['label'] }}</a>
                @endforeach
                @auth
                    <a href="{{ route('saya.profil') }}" class="ml-2 rounded-lg px-3 py-2 text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50">{{ auth()->user()->name }}</a>
                @else
                    <a href="{{ route('saya.login') }}" class="ml-2 rounded-lg bg-utama-600 px-4 py-2 text-white shadow-sm hover:bg-utama-700">Masuk</a>
                @endauth
            </nav>

            {{-- Menu HP: <details> bawaan browser, tanpa JavaScript --}}
            <details class="group relative lg:hidden">
                <summary class="list-none rounded-lg p-2 text-slate-700 hover:bg-slate-100 [&::-webkit-details-marker]:hidden" aria-label="Buka menu">
                    <svg class="size-6 group-open:hidden" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
                    <svg class="hidden size-6 group-open:block" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </summary>
                <nav class="absolute right-0 mt-2 w-56 rounded-2xl bg-white p-2 text-sm font-semibold text-slate-700 shadow-xl ring-1 ring-slate-200" aria-label="Menu utama">
                    @foreach ($menu as $item)
                        <a href="{{ $item['href'] }}" class="block rounded-lg px-3 py-2 hover:bg-slate-100">{{ $item['label'] }}</a>
                    @endforeach
                    @auth
                        <a href="{{ route('saya.profil') }}" class="mt-1 block rounded-lg px-3 py-2 text-utama-700 ring-1 ring-utama-200">{{ auth()->user()->name }}</a>
                    @else
                        <a href="{{ route('saya.login') }}" class="mt-1 block rounded-lg bg-utama-600 px-3 py-2 text-center text-white">Masuk</a>
                    @endauth
                </nav>
            </details>
        </div>
    </header>

    <main id="isi">
        @yield('isi')
    </main>

    <footer class="bg-slate-900 text-slate-400">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2">
                <div class="flex items-center gap-3">
                    <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="" class="size-10 object-contain">
                    <p class="text-lg font-extrabold text-white">{{ $namaSekolah }}</p>
                </div>
                @if ($sekolah)
                    <p class="mt-3 text-sm">NPSN {{ $sekolah->npsn }}@if ($sekolah->status_sekolah) · Sekolah {{ $sekolah->status_sekolah }}@endif</p>
                @endif
                @if ($mediaSosial !== [] || ($tautanWhatsapp ?? null))
                    <div class="mt-5 flex flex-wrap gap-2">
                        @if ($tautanWhatsapp ?? null)
                            <a href="{{ $tautanWhatsapp }}" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-500">{{ $labelWhatsapp === 'WhatsApp' ? 'WhatsApp' : 'WhatsApp '.$labelWhatsapp }}</a>
                        @endif
                        @foreach ($mediaSosial as $label => $url)
                            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-slate-300 hover:bg-white/10">{{ $label }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div>
                <p class="font-semibold text-white">Tautan</p>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($menu as $item)
                        <li><a href="{{ $item['href'] }}" class="hover:text-white">{{ $item['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>
            <div>
                <p class="font-semibold text-white">Akun</p>
                <ul class="mt-3 space-y-2 text-sm">
                    <li><a href="{{ route('saya.login') }}" class="hover:text-white">Masuk ke Sisfo</a></li>
                    <li><a href="{{ route('saya.profil') }}" class="hover:text-white">Saya</a></li>
                </ul>
            </div>
        </div>
        <div class="border-t border-white/10 py-5 text-center text-xs">© {{ now()->year }} {{ $namaSekolah }} · {{ \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_APLIKASI) }}</div>
    </footer>

    <script>
        // Animasi muncul saat bagian halaman terlihat. Tanpa dukungan IntersectionObserver, semua langsung tampil.
        (function () {
            var elemen = document.querySelectorAll('.muncul');
            if (! ('IntersectionObserver' in window)) { elemen.forEach(function (el) { el.classList.add('tampil'); }); return; }
            var amati = new IntersectionObserver(function (entri) {
                entri.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('tampil'); amati.unobserve(e.target); } });
            }, { threshold: 0.1 });
            elemen.forEach(function (el) { amati.observe(el); });
        })();
    </script>
</x-sisfo.dokumen>
