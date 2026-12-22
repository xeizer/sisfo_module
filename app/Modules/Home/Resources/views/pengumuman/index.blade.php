{{-- Daftar pengumuman publik: hanya yang berlaku, yang penting di atas. --}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $judul = 'Pengumuman — '.$namaSekolah;
    $deskripsi = 'Informasi resmi '.$namaSekolah.' untuk siswa, orang tua, dan masyarakat.';
    $gambar = \App\Models\Pengaturan::urlLogo();
    $kanonik = route('home.pengumuman');
@endphp
@extends('home::layouts.app')

@section('isi')
    @include('home::partials.judul-halaman', ['label' => 'Pengumuman', 'judulHalaman' => 'Pengumuman', 'sub' => $deskripsi])

    <section class="mx-auto max-w-3xl px-4 py-12">
        @if ($pengumuman->isEmpty())
            <div class="rounded-3xl bg-white px-6 py-16 text-center shadow-sm ring-1 ring-slate-200/70">
                <p class="font-semibold text-slate-800">Belum ada pengumuman yang berlaku</p>
                <p class="mt-1 text-sm text-slate-500">Pengumuman resmi sekolah akan tampil di sini.</p>
            </div>
        @else
            <ul class="divide-y divide-slate-100 rounded-3xl bg-white p-2 shadow-sm ring-1 ring-slate-200/70">
                @foreach ($pengumuman as $item)
                    @include('home::partials.baris-pengumuman', ['item' => $item])
                @endforeach
            </ul>

            @if ($pengumuman->hasPages())
                <div class="mt-8">{{ $pengumuman->links() }}</div>
            @endif
        @endif
        <p class="mt-6 text-center text-xs text-slate-400">Pengumuman yang sudah berakhir tidak ditampilkan.</p>
    </section>
@endsection
