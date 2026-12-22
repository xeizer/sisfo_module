{{-- Detail pengumuman publik. Tetap bisa dibuka setelah berakhir, dengan label "Sudah berakhir". --}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $zona = config('sisfo.zona_waktu');
    $judul = $pengumuman->judul.' — '.$namaSekolah;
    $deskripsi = \Illuminate\Support\Str::limit(trim(strip_tags($pengumuman->isiHtml())), 160);
    $gambar = \App\Models\Pengaturan::urlLogo();
    $kanonik = route('home.pengumuman.show', $pengumuman->slug);
    $tipeOg = 'article';
@endphp
@extends('home::layouts.app')

@section('isi')
    <article class="mx-auto max-w-3xl px-4 pb-20 pt-10">
        <nav class="text-xs text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-utama-700">Beranda</a> / <a href="{{ route('home.pengumuman') }}" class="hover:text-utama-700">Pengumuman</a>
        </nav>

        <div class="mt-4 flex flex-wrap gap-2">
            @if ($pengumuman->sudahBerakhir())
                <span class="rounded-full bg-slate-200 px-2.5 py-1 text-xs font-bold uppercase text-slate-700">Sudah berakhir</span>
            @endif
            @if ($pengumuman->penting)
                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold uppercase text-amber-800">Penting</span>
            @endif
        </div>
        <h1 class="mt-3 text-3xl font-extrabold leading-tight tracking-tight text-slate-900">{{ $pengumuman->judul }}</h1>
        <p class="mt-3 text-sm text-slate-500">
            Diumumkan <time datetime="{{ $pengumuman->terbit_pada->toIso8601String() }}">{{ $pengumuman->terbit_pada->timezone($zona)->translatedFormat('j F Y') }}</time>
            @if ($pengumuman->berakhir_pada)
                · {{ $pengumuman->sudahBerakhir() ? 'Berakhir' : 'Berlaku sampai' }} {{ $pengumuman->berakhir_pada->timezone($zona)->translatedFormat('j F Y, H:i') }}
            @endif
        </p>

        <div class="kabar-isi mt-8 rounded-3xl bg-white p-8 leading-8 text-slate-700 shadow-sm ring-1 ring-slate-200/70">{!! $pengumuman->isiHtml() !!}</div>

        @if ($pengumuman->urlLampiran())
            <a href="{{ $pengumuman->urlLampiran() }}" target="_blank" rel="noopener" class="mt-6 flex items-center gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 hover:ring-utama-300">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-xs font-extrabold text-rose-700">{{ $pengumuman->jenisLampiran() }}</span>
                <span class="min-w-0">
                    <span class="block font-semibold text-slate-900">Lampiran pengumuman</span>
                    <span class="text-xs text-slate-500">Buka atau unduh berkas {{ $pengumuman->jenisLampiran() }}</span>
                </span>
                <span class="ml-auto text-sm font-bold text-utama-700">Buka ↗</span>
            </a>
        @endif

        <div class="mt-12 border-t border-slate-200 pt-6">
            <a href="{{ route('home.pengumuman') }}" class="text-sm font-bold text-utama-700 hover:text-utama-800">← Semua pengumuman</a>
        </div>
    </article>

    <x-sisfo.gaya-markdown />
@endsection
