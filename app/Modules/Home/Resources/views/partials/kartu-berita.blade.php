{{-- Kartu berita untuk grid. $item: Berita yang sudah terbit. --}}
<article class="group overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-1 hover:shadow-xl">
    <a href="{{ route('home.berita.show', $item->slug) }}" class="block">
        <div class="aspect-[16/9] overflow-hidden">
            @if ($item->urlFotoSampul())
                <img src="{{ $item->urlFotoSampul() }}" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
            @else
                <div class="flex size-full items-center justify-center bg-gradient-to-br from-utama-100 to-utama-200">
                    <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="" class="size-16 object-contain opacity-50">
                </div>
            @endif
        </div>
        <div class="p-5">
            <p class="text-xs font-semibold text-slate-500"><time datetime="{{ $item->terbit_pada->toIso8601String() }}">{{ $item->terbit_pada->timezone(config('sisfo.zona_waktu'))->translatedFormat('j M Y') }}</time></p>
            <h3 class="mt-2 line-clamp-2 font-bold text-slate-900 group-hover:text-utama-700">{{ $item->judul }}</h3>
            @if ($item->ringkasan)
                <p class="mt-2 line-clamp-2 text-sm text-slate-500">{{ $item->ringkasan }}</p>
            @endif
        </div>
    </a>
</article>
