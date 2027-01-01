{{--
    Halaman publik sekolah. Setiap bagian hanya tampil bila isinya ada.
    Data dari BerandaController (profil Admin, Dapodik, Data Master). Semua teks di-escape.
--}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $judul = $namaSekolah.($tagline ? ' — '.$tagline : '');
    $deskripsi = $tagline ?? 'Laman resmi '.$namaSekolah.': profil sekolah, program keahlian, dan layanan digital.';
    $gambar = $fotoHero ?? ($galeri[0]['url'] ?? \App\Models\Pengaturan::urlLogo());
    // Kolase hero dari maks. 3 foto galeri pertama; foto hero hanya cadangan bila galeri kosong.
    $kolase = array_slice($galeri, 0, 3);
    $latarSambutan = $galeri[1]['url'] ?? ($galeri[0]['url'] ?? null);
    $logoProgram = array_values(array_filter($programKeahlian, fn (array $program): bool => filled($program['logo'])));
    $angka = fn (int $nilai): string => number_format($nilai, 0, ',', '.');
    $adaArah = $visi || $misi !== [] || $tujuan !== [];
    // Menu hanya menunjuk bagian yang benar-benar tampil.
    $menu = array_values(array_filter([
        $sambutan !== [] ? ['label' => 'Profil', 'href' => '#profil'] : ($adaArah ? ['label' => 'Profil', 'href' => '#visi'] : null),
        $programKeahlian !== [] ? ['label' => 'Program Keahlian', 'href' => '#jurusan'] : null,
        $beritaTerbaru->isNotEmpty() ? ['label' => 'Berita', 'href' => route('home.berita')] : null,
        $pengumumanTerbaru->isNotEmpty() ? ['label' => 'Pengumuman', 'href' => route('home.pengumuman')] : null,
        $galeri !== [] ? ['label' => 'Galeri', 'href' => '#galeri'] : null,
        ['label' => 'Layanan', 'href' => '#layanan'],
        ($sekolah || $alamat || $telepon || $email || $tautanWhatsapp) ? ['label' => 'Kontak', 'href' => '#kontak'] : null,
    ]));
    $warnaKartu = ['from-sky-500 to-cyan-600', 'from-violet-500 to-utama-600', 'from-pink-500 to-rose-600', 'from-emerald-500 to-teal-600', 'from-orange-500 to-amber-600', 'from-slate-500 to-slate-700', 'from-red-500 to-orange-600', 'from-lime-500 to-green-600'];
@endphp
@extends('home::layouts.app')

@section('isi')
    {{-- HERO --}}
    <section class="relative isolate overflow-hidden">
        @if ($kolase !== [])
            <div class="absolute inset-0 -z-10 bg-gradient-to-br from-utama-950 via-utama-800 to-utama-600"></div>
            <div class="absolute inset-0 -z-10 opacity-15" style="background-image: radial-gradient(circle at 1px 1px, white 1px, transparent 0); background-size: 26px 26px;"></div>
            <div class="absolute -top-32 -right-32 -z-10 size-96 rounded-full bg-sky-400/30 blur-3xl"></div>
        @elseif ($fotoHero)
            <img src="{{ $fotoHero }}" alt="" class="absolute inset-0 -z-20 size-full object-cover" fetchpriority="high">
            <div class="absolute inset-0 -z-10 bg-gradient-to-br from-utama-950/90 via-utama-900/70 to-utama-700/40"></div>
        @else
            <div class="absolute inset-0 -z-10 bg-gradient-to-br from-utama-900 via-utama-700 to-sky-600"></div>
            <div class="absolute inset-0 -z-10 opacity-20" style="background-image: radial-gradient(circle at 20% 30%, white 1px, transparent 1px); background-size: 28px 28px;"></div>
        @endif

        <div @class([
            'mx-auto max-w-6xl px-4',
            'grid items-center gap-12 pt-16 pb-28 lg:grid-cols-[1.05fr_1fr] lg:pt-20 lg:pb-36' => $kolase !== [],
            'pt-24 pb-28 sm:pt-32 sm:pb-36' => $kolase === [],
        ])>
            <div>
                @if ($sekolah)
                    <p class="muncul inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-white ring-1 ring-white/20 backdrop-blur">
                        <span class="size-1.5 rounded-full bg-emerald-400"></span>
                        {{ $sekolah->status_sekolah ? 'Sekolah '.$sekolah->status_sekolah.' · ' : '' }}NPSN {{ $sekolah->npsn }}
                    </p>
                @endif
                <h1 class="muncul mt-5 max-w-3xl text-4xl font-extrabold tracking-tight text-white sm:text-6xl">{{ $namaSekolah }}</h1>
                @if ($tagline)
                    <p class="muncul mt-5 max-w-2xl text-lg text-utama-100">{{ $tagline }}</p>
                @endif
                <div class="muncul mt-8 flex flex-wrap gap-3">
                    @if ($programKeahlian !== [])
                        <a href="#jurusan" class="rounded-xl bg-white px-5 py-3 text-sm font-bold text-utama-700 shadow-lg hover:bg-utama-50">Lihat Program Keahlian</a>
                    @endif
                    @if ($galeri !== [])
                        <a href="#galeri" class="rounded-xl bg-white/10 px-5 py-3 text-sm font-bold text-white ring-1 ring-white/30 backdrop-blur hover:bg-white/20">Suasana Sekolah →</a>
                    @else
                        <a href="#layanan" class="rounded-xl bg-white/10 px-5 py-3 text-sm font-bold text-white ring-1 ring-white/30 backdrop-blur hover:bg-white/20">Layanan Digital →</a>
                    @endif
                </div>
            </div>

            @if ($kolase !== [])
                {{-- Foto galeri ±680 px tampil ≤ 520 px agar tetap tajam. Susunan menyesuaikan jumlah foto. --}}
                @php
                    $posisi = match (count($kolase)) {
                        1 => ['top-0 left-0 h-full w-full -rotate-1'],
                        2 => ['top-0 left-0 h-[72%] w-[76%] -rotate-2', 'right-0 bottom-0 h-[52%] w-[62%] rotate-2'],
                        default => ['top-0 left-0 h-[72%] w-[70%] -rotate-2', 'top-6 right-0 h-[40%] w-[46%] rotate-3', 'right-2 bottom-0 h-[46%] w-[62%] -rotate-1'],
                    };
                @endphp
                <div class="muncul relative mx-auto h-[340px] w-full max-w-[520px] sm:h-[440px]">
                    @foreach ($kolase as $foto)
                        <figure class="absolute {{ $posisi[$loop->index] }} overflow-hidden rounded-3xl shadow-2xl ring-4 ring-white/90">
                            <img src="{{ $foto['url'] }}" alt="{{ $foto['keterangan'] ?? 'Foto '.$namaSekolah }}" class="size-full object-cover" @if ($loop->first) fetchpriority="high" @endif>
                        </figure>
                    @endforeach
                    @if ($statistik['program'] > 0 && count($kolase) > 1)
                        <div class="absolute bottom-10 left-0 hidden rounded-2xl bg-white px-4 py-3 shadow-xl sm:block">
                            <p class="text-2xl font-extrabold text-utama-700">{{ $angka($statistik['program']) }}</p>
                            <p class="text-xs font-medium text-slate-500">program keahlian</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>

    {{-- ANGKA --}}
    <section class="relative z-10 mx-auto -mt-14 max-w-6xl px-4" aria-label="Sekolah dalam angka">
        <div class="rounded-2xl bg-white shadow-xl ring-1 ring-slate-200/70">
            @php
                // Kotak program keahlian disembunyikan bila belum ada kelompok jurusan (hasil 0).
                $angkaSekolah = array_filter([
                    ['Siswa aktif', $statistik['siswa']],
                    ['Guru & Tendik', $statistik['gtk']],
                    ['Rombongan belajar', $statistik['rombel']],
                    $statistik['program'] > 0 ? ['Program keahlian', $statistik['program']] : null,
                ]);
            @endphp
            <dl @class(['grid grid-cols-2 gap-4 p-5 sm:p-6', 'sm:grid-cols-4' => count($angkaSekolah) === 4, 'sm:grid-cols-3' => count($angkaSekolah) === 3])>
                @foreach ($angkaSekolah as [$label, $nilai])
                    <div class="flex flex-col-reverse text-center">
                        <dt class="mt-1 text-sm text-slate-500">{{ $label }}</dt>
                        <dd class="text-3xl font-extrabold text-slate-900">{{ $angka($nilai) }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($sarana !== [])
                <div class="flex flex-wrap items-center justify-center gap-x-6 gap-y-3 border-t border-slate-100 px-5 py-4" aria-label="Sarana sekolah">
                    <span class="w-full text-center text-xs font-semibold tracking-widest text-slate-400 uppercase sm:w-auto">Sarana</span>
                    @foreach ($sarana as $satuSarana)
                        <p class="text-sm text-slate-600"><b class="text-lg font-extrabold text-slate-900">{{ $angka($satuSarana['jumlah']) }}</b> {{ $satuSarana['nama'] }}</p>
                    @endforeach
                </div>
            @endif
            @if ($logoProgram !== [])
                <div class="flex flex-wrap items-center justify-center gap-x-8 gap-y-4 border-t border-slate-100 px-5 py-4">
                    <span class="w-full text-center text-xs font-semibold tracking-widest text-slate-400 uppercase sm:w-auto">Program keahlian</span>
                    @foreach ($logoProgram as $program)
                        <a href="#jurusan" title="{{ $program['nama'] }}">
                            <img src="{{ $program['logo'] }}" alt="Logo {{ $program['kode'] ?? $program['nama'] }}" class="h-11 w-auto max-w-28 object-contain grayscale transition hover:grayscale-0" loading="lazy">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- SAMBUTAN --}}
    @if ($sambutan !== [])
        <section id="profil" class="relative isolate mt-6 scroll-mt-24 overflow-hidden py-20">
            @if ($latarSambutan)
                <img src="{{ $latarSambutan }}" alt="" class="absolute inset-0 -z-20 size-full scale-110 object-cover opacity-25 blur-sm" loading="lazy">
                <div class="absolute inset-0 -z-10 bg-gradient-to-b from-slate-50 via-slate-50/70 to-slate-50"></div>
            @endif
            <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 md:grid-cols-[2fr_3fr]">
                <div class="muncul relative mx-auto w-full max-w-xs md:max-w-none">
                    @if ($fotoKepsek)
                        <img src="{{ $fotoKepsek }}" alt="Foto {{ $kepalaSekolah?->nama_lengkap ?? 'kepala sekolah' }}" class="aspect-[4/5] w-full rounded-3xl object-cover shadow-lg" loading="lazy">
                    @else
                        <div class="flex aspect-[4/5] w-full items-center justify-center rounded-3xl bg-gradient-to-br from-utama-100 to-utama-200 shadow-lg">
                            <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="" class="size-32 object-contain opacity-60">
                        </div>
                    @endif
                    @if ($kepalaSekolah)
                        <div class="absolute -right-4 -bottom-4 rounded-2xl bg-utama-600 px-5 py-4 text-white shadow-xl">
                            <p class="text-xs font-medium text-utama-100">Kepala Sekolah</p>
                            <p class="font-bold">{{ $kepalaSekolah->nama_lengkap }}</p>
                        </div>
                    @endif
                </div>
                <div @class(['muncul', 'rounded-3xl bg-white/80 p-8 shadow-sm ring-1 ring-slate-200/70 backdrop-blur' => (bool) $latarSambutan])>
                    <p class="text-sm font-bold tracking-widest text-utama-600 uppercase">Sambutan</p>
                    <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">Selamat datang di {{ $namaSekolah }}</h2>
                    <div class="mt-5 space-y-4 leading-relaxed text-slate-600">
                        @foreach ($sambutan as $paragraf)
                            <p>{{ $paragraf }}</p>
                        @endforeach
                    </div>
                    @if ($adaArah)
                        <a href="#visi" class="mt-6 inline-flex items-center gap-1 text-sm font-bold text-utama-700 hover:text-utama-800">Baca visi &amp; misi →</a>
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- VISI MISI TUJUAN --}}
    @if ($adaArah)
        <section id="visi" @class(['scroll-mt-24 bg-white py-20', 'mt-14' => $sambutan === []])>
            <div class="mx-auto max-w-6xl px-4">
                <div class="text-center">
                    <p class="text-sm font-bold tracking-widest text-utama-600 uppercase">Arah Sekolah</p>
                    <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">Visi, Misi, dan Tujuan</h2>
                </div>
                <div class="mt-12 grid gap-6 lg:grid-cols-3">
                    @if ($visi)
                        <div @class(['muncul rounded-3xl bg-gradient-to-br from-utama-600 to-utama-800 p-7 text-white shadow-lg', 'lg:col-span-3' => $misi === []])>
                            <h3 class="text-xl font-bold">Visi</h3>
                            <p class="mt-3 leading-relaxed text-utama-100">{{ $visi }}</p>
                        </div>
                    @endif
                    @if ($misi !== [])
                        <div @class(['muncul rounded-3xl bg-slate-50 p-7 ring-1 ring-slate-200', 'lg:col-span-2' => (bool) $visi, 'lg:col-span-3' => ! $visi])>
                            <h3 class="text-xl font-bold text-slate-900">Misi</h3>
                            <ol class="mt-4 grid gap-3 sm:grid-cols-2">
                                @foreach ($misi as $poin)
                                    <li class="flex gap-3">
                                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-utama-100 text-sm font-bold text-utama-700">{{ $loop->iteration }}</span>
                                        <span>{{ $poin }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                    @if ($tujuan !== [])
                        <div class="muncul rounded-3xl bg-slate-50 p-7 ring-1 ring-slate-200 lg:col-span-3">
                            <h3 class="text-xl font-bold text-slate-900">Tujuan</h3>
                            <div class="mt-3 space-y-2 leading-relaxed">
                                @foreach ($tujuan as $paragraf)
                                    <p>{{ $paragraf }}</p>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- PROGRAM KEAHLIAN --}}
    @if ($programKeahlian !== [])
        <section id="jurusan" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-20">
            <div>
                <p class="text-sm font-bold tracking-widest text-utama-600 uppercase">Program Keahlian</p>
                <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">Pilih jalur keahlianmu</h2>
            </div>
            <div class="mt-12 grid gap-x-5 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($programKeahlian as $program)
                    <article class="muncul group relative rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-1 hover:shadow-xl">
                        <div @class(['relative overflow-hidden rounded-t-3xl bg-gradient-to-br', $warnaKartu[$loop->index % count($warnaKartu)], 'h-36' => (bool) $program['foto'], 'h-24' => ! $program['foto']])>
                            @if ($program['foto'])
                                <img src="{{ $program['foto'] }}" alt="" class="size-full object-cover" loading="lazy">
                            @endif
                        </div>
                        @if ($program['kode'])
                            <span class="absolute top-4 right-5 rounded-full bg-black/25 px-2.5 py-1 text-xs font-bold text-white backdrop-blur">{{ $program['kode'] }}</span>
                        @endif
                        @if ($program['logo'])
                            <div @class(['absolute left-6 flex size-24 items-center justify-center rounded-2xl bg-white p-2.5 shadow-lg ring-1 ring-slate-200', 'top-20' => (bool) $program['foto'], 'top-8' => ! $program['foto']])>
                                <img src="{{ $program['logo'] }}" alt="Logo {{ $program['kode'] ?? $program['nama'] }}" class="max-h-full max-w-full object-contain" loading="lazy">
                            </div>
                        @endif
                        <div @class(['px-6 pb-6', 'pt-14' => (bool) $program['logo'], 'pt-5' => ! $program['logo']])>
                            <h3 class="text-lg font-bold text-slate-900">{{ $program['nama'] }}</h3>
                            @if ($program['deskripsi'])
                                <p class="mt-2 text-sm text-slate-500">{{ $program['deskripsi'] }}</p>
                            @endif
                            <p class="mt-4 text-xs font-semibold text-utama-700">{{ $program['rombel'] }} rombel aktif</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- KABAR SEKOLAH: berita (1 besar + 2 kartu) dan pengumuman yang berlaku --}}
    @if ($beritaTerbaru->isNotEmpty() || $pengumumanTerbaru->isNotEmpty())
        @php $beritaUtama = $beritaTerbaru->first(); @endphp
        <section id="kabar" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-20">
            <div class="muncul flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-bold uppercase tracking-widest text-utama-600">Kabar Sekolah</p>
                    <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">{{ $beritaTerbaru->isNotEmpty() && $pengumumanTerbaru->isNotEmpty() ? 'Berita dan pengumuman terbaru' : ($beritaTerbaru->isNotEmpty() ? 'Berita terbaru' : 'Pengumuman terbaru') }}</h2>
                </div>
                @if ($beritaTerbaru->isNotEmpty())
                    <a href="{{ route('home.berita') }}" class="text-sm font-bold text-utama-700 hover:text-utama-800">Semua berita →</a>
                @endif
            </div>

            <div @class(['muncul mt-10 grid gap-8', 'lg:grid-cols-[2fr_1fr]' => $beritaTerbaru->isNotEmpty() && $pengumumanTerbaru->isNotEmpty()])>
                @if ($beritaUtama)
                    <div class="grid gap-5 sm:grid-cols-2">
                        <article class="group overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70 transition hover:shadow-xl sm:col-span-2">
                            <a href="{{ route('home.berita.show', $beritaUtama->slug) }}" class="grid sm:grid-cols-2">
                                <div class="aspect-[16/10] overflow-hidden sm:aspect-auto sm:h-full">
                                    @if ($beritaUtama->urlFotoSampul())
                                        <img src="{{ $beritaUtama->urlFotoSampul() }}" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
                                    @else
                                        <div class="flex size-full min-h-48 items-center justify-center bg-gradient-to-br from-utama-100 to-utama-200">
                                            <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="" class="size-20 object-contain opacity-50">
                                        </div>
                                    @endif
                                </div>
                                <div class="flex flex-col justify-center p-6">
                                    <p class="text-xs font-semibold text-slate-500"><time datetime="{{ $beritaUtama->terbit_pada->toIso8601String() }}">{{ $beritaUtama->terbit_pada->timezone(config('sisfo.zona_waktu'))->translatedFormat('j M Y') }}</time></p>
                                    <h3 class="mt-2 text-xl font-extrabold text-slate-900 group-hover:text-utama-700">{{ $beritaUtama->judul }}</h3>
                                    @if ($beritaUtama->ringkasan)
                                        <p class="mt-3 text-sm text-slate-500">{{ $beritaUtama->ringkasan }}</p>
                                    @endif
                                    <span class="mt-4 text-sm font-bold text-utama-700">Baca selengkapnya →</span>
                                </div>
                            </a>
                        </article>
                        @foreach ($beritaTerbaru->skip(1) as $item)
                            @include('home::partials.kartu-berita', ['item' => $item])
                        @endforeach
                    </div>
                @endif

                @if ($pengumumanTerbaru->isNotEmpty())
                    <aside class="self-start rounded-3xl bg-white p-2 shadow-sm ring-1 ring-slate-200/70">
                        <div class="flex items-center justify-between px-4 pb-2 pt-4">
                            <h3 class="font-bold text-slate-900">Pengumuman</h3>
                            <a href="{{ route('home.pengumuman') }}" class="text-xs font-bold text-utama-700">Semua →</a>
                        </div>
                        <ul class="divide-y divide-slate-100">
                            @foreach ($pengumumanTerbaru as $item)
                                @include('home::partials.baris-pengumuman', ['item' => $item])
                            @endforeach
                        </ul>
                    </aside>
                @endif
            </div>
        </section>
    @endif

    {{-- GALERI --}}
    @if ($galeri !== [])
        <section id="galeri" class="scroll-mt-24 bg-white py-20">
            <div class="mx-auto max-w-6xl px-4">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-sm font-bold tracking-widest text-utama-600 uppercase">Galeri</p>
                        <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">Suasana sekolah</h2>
                    </div>
                    <p class="text-sm text-slate-500">Klik foto untuk memperbesar.</p>
                </div>
                <ul class="mt-10 grid auto-rows-[160px] grid-cols-2 gap-4 md:auto-rows-[220px] md:grid-cols-4">
                    @foreach ($galeri as $foto)
                        {{-- Pola bento: foto ke-1, 7, ... besar (2×2); sisanya lebar (2 kolom). --}}
                        <li @class(['muncul col-span-2', 'row-span-2' => $loop->index % 6 === 0])>
                            <button type="button" data-foto="{{ $foto['url'] }}" data-keterangan="{{ $foto['keterangan'] }}" class="group relative size-full overflow-hidden rounded-3xl focus-visible:ring-4 focus-visible:ring-utama-400 focus-visible:outline-none">
                                <img src="{{ $foto['url'] }}" alt="{{ $foto['keterangan'] ?? 'Foto galeri '.$loop->iteration }}" class="size-full object-cover transition duration-500 group-hover:scale-105" loading="lazy">
                                @if ($foto['keterangan'])
                                    <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-4 pt-12 text-left text-sm font-semibold text-white">{{ $foto['keterangan'] }}</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>

            <dialog id="pratinjau-galeri" class="m-auto max-w-[min(64rem,92vw)] bg-transparent p-0 backdrop:bg-slate-950/85" aria-label="Pratinjau foto">
                <figure class="relative">
                    <img src="" alt="" class="max-h-[80vh] w-auto rounded-2xl" data-pratinjau-foto>
                    <figcaption class="mt-3 text-center text-sm font-medium text-white" data-pratinjau-keterangan></figcaption>
                    <form method="dialog">
                        <button class="absolute -top-3 -right-3 flex size-9 items-center justify-center rounded-full bg-white text-lg font-bold text-slate-800 shadow" aria-label="Tutup">×</button>
                    </form>
                </figure>
            </dialog>
            <script>
                // Pembesaran foto galeri memakai <dialog> bawaan browser. Teks dipasang via textContent (aman dari HTML).
                (function () {
                    var dialog = document.getElementById('pratinjau-galeri');
                    if (!dialog || typeof dialog.showModal !== 'function') { return; }
                    var foto = dialog.querySelector('[data-pratinjau-foto]');
                    var keterangan = dialog.querySelector('[data-pratinjau-keterangan]');
                    document.querySelectorAll('#galeri [data-foto]').forEach(function (tombol) {
                        tombol.addEventListener('click', function () {
                            foto.src = tombol.dataset.foto;
                            foto.alt = tombol.dataset.keterangan || '';
                            keterangan.textContent = tombol.dataset.keterangan || '';
                            dialog.showModal();
                        });
                    });
                    dialog.addEventListener('click', function (e) { if (e.target === dialog) { dialog.close(); } });
                })();
            </script>
        </section>
    @endif

    {{-- LAYANAN DIGITAL --}}
    <section id="layanan" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-20">
        <div class="overflow-hidden rounded-3xl bg-gradient-to-br from-utama-950 to-utama-800 p-8 text-white sm:p-12">
            <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Layanan digital sekolah</h2>
            <p class="mt-2 max-w-xl text-utama-200">Satu akun untuk semua layanan. Masuk memakai NISN, NIP, atau email.</p>
            <ul class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($layanan as $item)
                    <li>
                        <a href="{{ $item['url'] }}" class="block h-full rounded-2xl bg-white/10 p-4 ring-1 ring-white/15 hover:bg-white/20">
                            <span class="flex items-center justify-between gap-2">
                                <span class="font-bold">{{ $item['nama'] }}</span>
                                @if ($item['segera'])
                                    <span class="rounded-full bg-white/15 px-2 py-0.5 text-[10px] font-semibold tracking-wide uppercase">Segera</span>
                                @endif
                            </span>
                            <span class="mt-1 block text-xs text-utama-200">{{ $item['deskripsi'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- KONTAK --}}
    @if ($sekolah || $alamat || $telepon || $email || $tautanWhatsapp)
        <section id="kontak" class="scroll-mt-24 bg-white py-20">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 lg:grid-cols-2">
                <div>
                    <p class="text-sm font-bold tracking-widest text-utama-600 uppercase">Kontak</p>
                    <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">Kunjungi kami</h2>
                    <dl class="mt-8 space-y-5 text-sm">
                        @foreach ([
                            ['Alamat', $alamat, null],
                            ['Telepon', $telepon, $telepon ? 'tel:'.preg_replace('/[^0-9+]/', '', $telepon) : null],
                            [$labelWhatsapp, $tautanWhatsapp ? $whatsapp : null, $tautanWhatsapp],
                            ['Email', $email, $email ? 'mailto:'.$email : null],
                        ] as [$label, $nilai, $tautan])
                            @if (filled($nilai))
                                <div class="flex gap-4">
                                    <dt class="w-20 shrink-0 font-semibold text-slate-900">{{ $label }}</dt>
                                    <dd class="text-slate-600">
                                        @if ($tautan)
                                            <a href="{{ $tautan }}" @if (str_starts_with($tautan, 'https://')) target="_blank" rel="noopener noreferrer" @endif class="hover:text-utama-700">{{ $nilai }}</a>
                                        @else
                                            {{ $nilai }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                    @if ($tautanWhatsapp)
                        <a href="{{ $tautanWhatsapp }}" target="_blank" rel="noopener noreferrer" class="mt-8 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-3 text-sm font-bold text-white shadow hover:bg-emerald-700">
                            <svg class="size-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.8-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.4.8 3.2.6a2.8 2.8 0 0 0 1.8-1.3 2.3 2.3 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3Z"/></svg>
                            Chat {{ $labelWhatsapp }}
                        </a>
                    @endif
                </div>
                @if ($tautanPeta)
                    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-100 via-sky-100 to-utama-100 ring-1 ring-slate-200">
                        <div class="absolute inset-0 opacity-40" style="background-image: linear-gradient(#94a3b8 1px, transparent 1px), linear-gradient(90deg, #94a3b8 1px, transparent 1px); background-size: 40px 40px;"></div>
                        <div class="relative flex h-full min-h-72 flex-col items-center justify-center p-8 text-center">
                            <svg class="size-10 text-utama-600" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" d="m11.54 22.351.07.04.028.016a.76.76 0 0 0 .723 0l.028-.015.071-.041a16.975 16.975 0 0 0 1.144-.742 19.58 19.58 0 0 0 2.683-2.282c1.944-1.99 3.963-4.98 3.963-8.827a8.25 8.25 0 0 0-16.5 0c0 3.846 2.02 6.837 3.963 8.827a19.58 19.58 0 0 0 2.682 2.282 16.975 16.975 0 0 0 1.145.742ZM12 13.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" clip-rule="evenodd"/></svg>
                            <p class="mt-3 font-bold text-slate-900">{{ $namaSekolah }}</p>
                            <a href="{{ $tautanPeta }}" target="_blank" rel="noopener noreferrer" class="mt-5 rounded-xl bg-utama-600 px-5 py-2.5 text-sm font-bold text-white shadow hover:bg-utama-700">Buka di Google Maps</a>
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @endif
@endsection
