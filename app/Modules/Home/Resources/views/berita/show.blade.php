{{-- Detail berita publik. Isi Markdown dirender aman (HTML dibuang, link berbahaya diblokir). Nama penulis tidak ditampilkan. --}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $judul = $berita->judul.' — '.$namaSekolah;
    $deskripsi = $berita->ringkasan ?: \Illuminate\Support\Str::limit(trim(strip_tags($berita->isiHtml())), 160);
    $gambar = $berita->urlFotoSampul() ?? \App\Models\Pengaturan::urlLogo();
    $kanonik = route('home.berita.show', $berita->slug);
    $tipeOg = 'article';
@endphp
@extends('home::layouts.app')

@section('isi')
    <article class="mx-auto max-w-3xl px-4 pt-10">
        <nav class="text-xs text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-utama-700">Beranda</a> / <a href="{{ route('home.berita') }}" class="hover:text-utama-700">Berita</a>
        </nav>
        <h1 class="mt-4 text-3xl font-extrabold leading-tight tracking-tight text-slate-900 sm:text-4xl">{{ $berita->judul }}</h1>
        <p class="mt-4 text-sm text-slate-500">
            <time datetime="{{ $berita->terbit_pada->toIso8601String() }}">{{ $berita->terbit_pada->timezone(config('sisfo.zona_waktu'))->translatedFormat('l, j F Y') }}</time>
            · Humas {{ $namaSekolah }}
        </p>

        @if ($berita->urlFotoSampul())
            <figure class="mt-8 overflow-hidden rounded-3xl">
                <img src="{{ $berita->urlFotoSampul() }}" alt="" class="w-full object-cover">
            </figure>
        @endif

        <div class="kabar-isi mt-8 rounded-3xl bg-white p-6 text-[17px] leading-8 text-slate-700 shadow-sm ring-1 ring-slate-200/70 sm:p-10">{!! $berita->isiHtml() !!}</div>

        <div class="mt-12 border-t border-slate-200 pt-6">
            <a href="{{ route('home.berita') }}" class="text-sm font-bold text-utama-700 hover:text-utama-800">← Kembali ke daftar berita</a>
        </div>
    </article>

    @if ($lainnya->isNotEmpty())
        <section class="mx-auto mt-16 max-w-6xl px-4 pb-20">
            <h2 class="text-xl font-extrabold text-slate-900">Berita lainnya</h2>
            <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($lainnya as $item)
                    @include('home::partials.kartu-berita', ['item' => $item])
                @endforeach
            </div>
        </section>
    @else
        <div class="pb-20"></div>
    @endif

    <x-sisfo.gaya-markdown />
@endsection
