{{-- Daftar berita publik: kotak cari, grid 9 per halaman. --}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $judul = 'Berita — '.$namaSekolah;
    $deskripsi = 'Kegiatan, prestasi, dan kabar terbaru dari '.$namaSekolah.'.';
    $gambar = $berita->first()?->urlFotoSampul() ?? \App\Models\Pengaturan::urlLogo();
    $kanonik = route('home.berita');
@endphp
@extends('home::layouts.app')

@section('isi')
    @include('home::partials.judul-halaman', ['label' => 'Berita', 'judulHalaman' => 'Berita Sekolah', 'sub' => $deskripsi])

    <section class="mx-auto max-w-6xl px-4 py-12">
        <form method="GET" action="{{ route('home.berita') }}" class="mb-8 flex max-w-md gap-2" role="search">
            <label for="cari" class="sr-only">Cari berita</label>
            <input id="cari" type="search" name="cari" value="{{ $cari }}" maxlength="100" placeholder="Cari berita..."
                class="w-full rounded-xl border-0 bg-white px-4 py-2.5 text-sm shadow-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <button type="submit" class="rounded-xl bg-utama-600 px-4 text-sm font-semibold text-white hover:bg-utama-700">Cari</button>
        </form>

        @if ($berita->isEmpty())
            <div class="rounded-3xl bg-white px-6 py-16 text-center shadow-sm ring-1 ring-slate-200/70">
                @if ($cari !== '')
                    <p class="font-semibold text-slate-800">Tidak ada berita dengan kata "{{ $cari }}"</p>
                    <a href="{{ route('home.berita') }}" class="mt-2 inline-block text-sm font-semibold text-utama-700">Lihat semua berita</a>
                @else
                    <p class="font-semibold text-slate-800">Belum ada berita</p>
                    <p class="mt-1 text-sm text-slate-500">Kabar terbaru sekolah akan tampil di sini.</p>
                @endif
            </div>
        @else
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($berita as $item)
                    @include('home::partials.kartu-berita', ['item' => $item])
                @endforeach
            </div>

            @if ($berita->hasPages())
                <div class="mt-12">{{ $berita->links() }}</div>
            @endif
        @endif
    </section>
@endsection
