{{--
    Halaman publik sekolah. Setiap bagian hanya tampil bila isinya ada.
    Data dari BerandaController (profil Admin, Dapodik, Data Master). Semua teks di-escape.
--}}
@php
    $namaSekolah = \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH);
    $judul = $namaSekolah.($tagline ? ' — '.$tagline : '');
    $deskripsi = $tagline ?? 'Laman resmi '.$namaSekolah.': profil sekolah, program keahlian, dan layanan digital.';
    $gambar = $fotoHero ?? \App\Models\Pengaturan::urlLogo();
    $angka = fn (int $nilai): string => number_format($nilai, 0, ',', '.');
    $adaArah = $visi || $misi !== [] || $tujuan !== [];
    // Menu hanya menunjuk bagian yang benar-benar tampil.
    $menu = array_values(array_filter([
        $sambutan !== [] ? ['label' => 'Profil', 'href' => '#profil'] : ($adaArah ? ['label' => 'Profil', 'href' => '#visi'] : null),
        $programKeahlian !== [] ? ['label' => 'Program Keahlian', 'href' => '#jurusan'] : null,
        ['label' => 'Layanan', 'href' => '#layanan'],
        ($sekolah || $alamat) ? ['label' => 'Kontak', 'href' => '#kontak'] : null,
    ]));
    $warnaKartu = ['from-sky-500 to-cyan-600', 'from-violet-500 to-utama-600', 'from-pink-500 to-rose-600', 'from-emerald-500 to-teal-600', 'from-orange-500 to-amber-600', 'from-slate-500 to-slate-700', 'from-red-500 to-orange-600', 'from-lime-500 to-green-600'];
@endphp
@extends('home::layouts.app')

@section('isi')
    {{-- HERO --}}
    <section class="relative isolate overflow-hidden">
        @if ($fotoHero)
            <img src="{{ $fotoHero }}" alt="" class="absolute inset-0 -z-20 size-full object-cover" fetchpriority="high">
            <div class="absolute inset-0 -z-10 bg-gradient-to-br from-utama-950/90 via-utama-900/70 to-utama-700/40"></div>
        @else
            <div class="absolute inset-0 -z-10 bg-gradient-to-br from-utama-900 via-utama-700 to-sky-600"></div>
            <div class="absolute inset-0 -z-10 opacity-20" style="background-image: radial-gradient(circle at 20% 30%, white 1px, transparent 1px); background-size: 28px 28px;"></div>
        @endif

        <div class="mx-auto max-w-6xl px-4 pt-24 pb-28 sm:pt-32 sm:pb-36">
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
                <a href="#layanan" class="rounded-xl bg-white/10 px-5 py-3 text-sm font-bold text-white ring-1 ring-white/30 backdrop-blur hover:bg-white/20">Layanan Digital →</a>
            </div>
        </div>
    </section>

    {{-- ANGKA --}}
    <section class="relative z-10 mx-auto -mt-14 max-w-6xl px-4" aria-label="Sekolah dalam angka">
        <dl class="grid grid-cols-2 gap-4 rounded-2xl bg-white p-5 shadow-xl ring-1 ring-slate-200/70 sm:grid-cols-4 sm:p-6">
            @foreach ([['Siswa aktif', $statistik['siswa']], ['Guru & Tendik', $statistik['gtk']], ['Rombongan belajar', $statistik['rombel']], ['Program keahlian', $statistik['program']]] as [$label, $nilai])
                <div class="flex flex-col-reverse text-center">
                    <dt class="mt-1 text-sm text-slate-500">{{ $label }}</dt>
                    <dd class="text-3xl font-extrabold text-slate-900">{{ $angka($nilai) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- SAMBUTAN --}}
    @if ($sambutan !== [])
        <section id="profil" class="mx-auto max-w-6xl scroll-mt-24 px-4 py-20">
            <div class="grid items-center gap-10 md:grid-cols-[2fr_3fr]">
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
                <div class="muncul">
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
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($programKeahlian as $program)
                    <article class="muncul group overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-1 hover:shadow-xl">
                        <div class="relative h-36 bg-gradient-to-br {{ $warnaKartu[$loop->index % count($warnaKartu)] }}">
                            @if ($program['foto'])
                                <img src="{{ $program['foto'] }}" alt="" class="size-full object-cover" loading="lazy">
                            @endif
                            @if ($program['kode'])
                                <span class="absolute top-5 left-5 rounded-xl bg-white/90 px-3 py-1.5 text-lg font-extrabold text-slate-900 shadow">{{ $program['kode'] }}</span>
                            @endif
                        </div>
                        <div class="p-5">
                            <h3 class="font-bold text-slate-900">{{ $program['nama'] }}</h3>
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
    @if ($sekolah || $alamat)
        <section id="kontak" class="scroll-mt-24 bg-white py-20">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 lg:grid-cols-2">
                <div>
                    <p class="text-sm font-bold tracking-widest text-utama-600 uppercase">Kontak</p>
                    <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">Kunjungi kami</h2>
                    <dl class="mt-8 space-y-5 text-sm">
                        @foreach ([['Alamat', $alamat, null], ['Telepon', $sekolah?->nomor_telepon, $sekolah?->nomor_telepon ? 'tel:'.preg_replace('/[^0-9+]/', '', $sekolah->nomor_telepon) : null], ['Email', $sekolah?->email, $sekolah?->email ? 'mailto:'.$sekolah->email : null]] as [$label, $nilai, $tautan])
                            @if (filled($nilai))
                                <div class="flex gap-4">
                                    <dt class="w-20 shrink-0 font-semibold text-slate-900">{{ $label }}</dt>
                                    <dd class="text-slate-600">
                                        @if ($tautan)
                                            <a href="{{ $tautan }}" class="hover:text-utama-700">{{ $nilai }}</a>
                                        @else
                                            {{ $nilai }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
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
