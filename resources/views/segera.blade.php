{{-- Halaman sementara untuk subdomain modul yang belum dibuat. --}}
@php
    $modul = config('sisfo.modul_segera', [])[$subdomain];

    $kataMutiara = collect([
        ['Roma tidak dibangun dalam sehari.', 'Peribahasa'],
        ['Sedikit demi sedikit, lama-lama menjadi bukit.', 'Peribahasa'],
        ['Berakit-rakit ke hulu, berenang-renang ke tepian. Bersakit-sakit dahulu, bersenang-senang kemudian.', 'Pantun lama'],
        ['Di mana ada kemauan, di situ ada jalan.', 'Peribahasa'],
        ['Ing ngarsa sung tuladha, ing madya mangun karsa, tut wuri handayani.', 'Ki Hajar Dewantara'],
        ['Pendidikan adalah senjata paling ampuh yang bisa kamu gunakan untuk mengubah dunia.', 'Nelson Mandela'],
        ['Orang boleh pandai setinggi langit, tapi selama ia tidak menulis, ia akan hilang di dalam masyarakat dan dari sejarah.', 'Pramoedya Ananta Toer'],
    ])->random();
@endphp
<x-sisfo.dokumen :title="$modul['nama']" :livewire="false" class="flex flex-col">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ route('home') }}" class="font-semibold text-slate-900">{{ \App\Models\Pengaturan::namaLengkap() }}</a>

            <x-sisfo.menu-akun />
        </div>
    </header>

    <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-12">
        <div class="text-center">
            <span class="inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800">Sedang Dalam Pengembangan</span>

            <h1 class="mt-4 text-2xl font-semibold text-slate-900 sm:text-3xl">
                {{ $modul['nama'] }}
            </h1>

            <p class="mx-auto mt-3 max-w-xl text-slate-600">
                {{ $modul['deskripsi'] }}
            </p>

            <figure class="mx-auto mt-8 max-w-lg border-l-4 border-sky-300 pl-4 text-left">
                <blockquote class="italic text-slate-700">&ldquo;{{ $kataMutiara[0] }}&rdquo;</blockquote>
                <figcaption class="mt-2 text-sm text-slate-500">&mdash; {{ $kataMutiara[1] }}</figcaption>
            </figure>
        </div>

        <p class="mt-8 text-center">
            <a href="{{ route('home') }}" class="text-sm text-sky-700 hover:underline">&larr; Kembali ke beranda</a>
        </p>
    </main>

    <footer class="py-6 text-center text-xs text-slate-500">{{ \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH) }}</footer>
</x-sisfo.dokumen>
