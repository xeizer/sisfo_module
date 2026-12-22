{{-- Layout modul Admin: sidebar melayang (bisa diciutkan) + bar atas "Admin Area" + konten. --}}
@php
    $kelompokMenu = [
        ['label' => 'Utama', 'menu' => [
            ['label' => 'Beranda', 'ikon' => 'home', 'route' => 'admin.beranda'],
        ]],
        ['label' => 'Pengguna', 'menu' => [
            ['label' => 'Pengguna', 'ikon' => 'users', 'route' => 'admin.pengguna', 'izin' => 'viewAny', 'izinModel' => \App\Models\User::class],
            ['label' => 'Akun GTK', 'ikon' => 'user-plus', 'route' => 'admin.akun-gtk', 'izin' => 'create', 'izinModel' => \App\Models\User::class],
            ['label' => 'Akun Siswa', 'ikon' => 'academic-cap', 'route' => 'admin.akun-siswa', 'izin' => 'create', 'izinModel' => \App\Models\User::class],
            ['label' => 'Hak Akses', 'ikon' => 'shield-check', 'route' => 'admin.hak-akses', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::KelolaHakAkses->value],
        ]],
        ['label' => 'Data', 'menu' => [
            ['label' => 'Sinkron Dapodik', 'ikon' => 'arrow-path', 'route' => 'admin.sinkron', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::SinkronDapodik->value],
            ['label' => 'Data Master', 'ikon' => 'folder', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::LihatMaster->value, 'anak' => [
                ['label' => 'Siswa', 'route' => 'admin.master.siswa'],
                ['label' => 'GTK', 'route' => 'admin.master.gtk'],
                ['label' => 'Rombel', 'route' => 'admin.master.rombel'],
                ['label' => 'Jurusan', 'route' => 'admin.master.jurusan'],
            ]],
        ]],
        ['label' => 'Informasi Sekolah', 'menu' => [
            ['label' => 'Profil Sekolah', 'ikon' => 'rectangle-stack', 'route' => 'admin.profil-sekolah', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::KelolaProfil->value],
            ['label' => 'Berita', 'ikon' => 'newspaper', 'route' => 'admin.berita', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::KelolaBerita->value],
            ['label' => 'Pengumuman', 'ikon' => 'megaphone', 'route' => 'admin.pengumuman', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::KelolaPengumuman->value],
        ]],
        ['label' => 'Sistem', 'menu' => [
            ['label' => 'Pengaturan', 'ikon' => 'adjustments-horizontal', 'route' => 'admin.pengaturan', 'izin' => \App\Modules\Admin\Enums\IzinAdmin::KelolaPengaturan->value],
            ['label' => 'Aplikasi Lain', 'ikon' => 'squares-2x2', 'anak' => [
                ['label' => 'Beranda Sekolah', 'url' => route('home')],
                ['label' => 'Saya', 'url' => route('saya.profil')],
                ...collect(config('sisfo.modul_segera', []))
                    ->map(fn (array $modul, string $kode): array => ['label' => $modul['nama'], 'url' => route('segera.'.$kode)])
                    ->values()
                    ->all(),
            ]],
        ]],
    ];

    // Sembunyikan menu yang tidak boleh dibuka pengguna ini.
    foreach ($kelompokMenu as $i => $kelompok) {
        $kelompokMenu[$i]['menu'] = array_values(array_filter(
            $kelompok['menu'],
            fn (array $item): bool => ! isset($item['izin']) || auth()->user()->can($item['izin'], $item['izinModel'] ?? []),
        ));
    }
    $kelompokMenu = array_values(array_filter($kelompokMenu, fn (array $kelompok): bool => $kelompok['menu'] !== []));

    // Breadcrumb otomatis: cari menu (atau submenu) yang cocok dengan route aktif.
    $remah = ['Admin'];
    foreach ($kelompokMenu as $kelompok) {
        foreach ($kelompok['menu'] as $item) {
            if (isset($item['route']) && request()->routeIs($item['route'], $item['route'].'.*')) {
                $remah[] = $item['label'];
            }
            foreach ($item['anak'] ?? [] as $anak) {
                if (isset($anak['route']) && request()->routeIs($anak['route'])) {
                    array_push($remah, $item['label'], $anak['label']);
                }
            }
        }
    }

    // Contoh isi dropdown (hard-code), belum terhubung ke sistem.
    $dropdownInfo = [
        ['nama' => 'Notifikasi', 'ikon' => 'bell', 'isi' => [
            ['judul' => 'Sinkron Dapodik semester 20261 berhasil', 'waktu' => '10 menit lalu', 'ikon' => 'arrow-path', 'warna' => 'bg-emerald-50 text-emerald-600'],
            ['judul' => '3 akun GTK baru menunggu aktivasi', 'waktu' => '1 jam lalu', 'ikon' => 'users', 'warna' => 'bg-utama-50 text-utama-600'],
            ['judul' => 'Pencadangan database selesai', 'waktu' => 'Kemarin', 'ikon' => 'shield-check', 'warna' => 'bg-amber-50 text-amber-600'],
        ]],
        ['nama' => 'Pesan', 'ikon' => 'envelope', 'isi' => [
            ['judul' => 'Wakasek Kurikulum: mohon cek data rombel XI', 'waktu' => '30 menit lalu', 'ikon' => 'envelope', 'warna' => 'bg-utama-50 text-utama-600'],
            ['judul' => 'Operator: jadwal sinkron berikutnya hari Senin', 'waktu' => '2 hari lalu', 'ikon' => 'envelope', 'warna' => 'bg-slate-100 text-slate-600'],
        ]],
    ];
@endphp
<x-sisfo.dokumen :title="$title ?? null">
    <div x-data="{
            ciut: $persist(false).as('admin-sidebar-ciut'),
            laci: false,
            desktop() { return window.matchMedia('(min-width: 1024px)').matches },
        }"
        @keydown.escape.window="laci = false"
        class="min-h-screen lg:flex lg:gap-4 lg:p-4 print:block print:p-0">
        {{-- Latar gelap saat sidebar dibuka di layar kecil --}}
        <div x-show="laci" x-cloak x-transition.opacity @click="laci = false" class="print:hidden fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-sm lg:hidden"></div>

        <aside :class="{ 'translate-x-0!': laci, 'lg:w-20': ciut }"
            class="print:hidden fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-white text-sm shadow-xl transition-all duration-200 lg:sticky lg:top-4 lg:h-[calc(100vh-2rem)] lg:translate-none lg:rounded-2xl lg:shadow-sm lg:ring-1 lg:ring-slate-200">
            <div class="flex h-20 shrink-0 items-center gap-3 px-5" :class="{ 'lg:justify-center lg:px-0': ciut }">
                <a href="{{ route('admin.beranda') }}" wire:navigate class="flex min-w-0 items-center gap-3">
                    <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="Logo {{ \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH) }}" class="size-11 shrink-0 object-contain">
                    <span class="min-w-0 leading-tight" :class="{ 'lg:hidden': ciut }">
                        <span class="block truncate text-base font-extrabold tracking-tight text-slate-900 uppercase">{{ \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_APLIKASI) }}</span>
                        <span class="block truncate text-xs font-medium text-slate-500">{{ \App\Models\Pengaturan::ambil(\App\Models\Pengaturan::NAMA_SEKOLAH) }}</span>
                    </span>
                </a>
                <button type="button" @click="laci = false" class="ml-auto rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 lg:hidden" aria-label="Tutup menu">
                    <x-sisfo.ikon nama="x-mark" />
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 pb-4" aria-label="Menu Admin">
                @foreach ($kelompokMenu as $kelompok)
                    <p class="px-3 pb-1.5 pt-5 text-[11px] font-bold uppercase tracking-widest text-slate-400" :class="{ 'lg:hidden': ciut }">{{ $kelompok['label'] }}</p>
                    <div class="mx-3 my-3 hidden border-t border-slate-200" :class="{ 'lg:block': ciut }"></div>

                    <div class="space-y-1">
                        @foreach ($kelompok['menu'] as $item)
                            @isset($item['anak'])
                                @php
                                    $berisiHalamanAktif = collect($item['anak'])->contains(fn (array $anak): bool => isset($anak['route']) && request()->routeIs($anak['route']));
                                @endphp
                                <div x-data="{ buka: @js($berisiHalamanAktif), terbang: false }"
                                    @mouseenter="terbang = ciut && desktop()" @mouseleave="terbang = false" @click.outside="terbang = false">
                                    <button type="button" x-ref="pemicu" :aria-expanded="buka"
                                        @click="ciut && desktop() ? terbang = ! terbang : buka = ! buka"
                                        :class="{ 'lg:justify-center': ciut }"
                                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900">
                                        <x-sisfo.ikon :nama="$item['ikon']" class="size-5 shrink-0" />
                                        <span class="flex-1 truncate text-left" :class="{ 'lg:hidden': ciut }">{{ $item['label'] }}</span>
                                        <span class="text-slate-400 transition-transform" :class="{ 'rotate-180': buka, 'lg:hidden': ciut }">
                                            <x-sisfo.ikon nama="chevron-down" class="size-4" />
                                        </span>
                                    </button>

                                    <div x-show="buka" x-collapse x-cloak :class="{ 'lg:hidden': ciut }">
                                        <div class="ml-5 mt-1 space-y-0.5 border-l border-slate-200 pl-3">
                                            @foreach ($item['anak'] as $anak)
                                                @include('admin::layouts.partials.tautan', ['item' => $anak, 'anak' => true])
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- Submenu melayang saat sidebar diciutkan (desktop) --}}
                                    <div x-show="terbang" x-cloak x-transition.opacity x-anchor.right-start.fixed="$refs.pemicu" class="z-50 pl-3">
                                        <div class="max-h-[70vh] w-60 space-y-0.5 overflow-y-auto rounded-xl bg-white p-2 shadow-xl ring-1 ring-slate-200">
                                            <p class="px-3 pb-1 pt-1.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">{{ $item['label'] }}</p>
                                            @foreach ($item['anak'] as $anak)
                                                @include('admin::layouts.partials.tautan', ['item' => $anak, 'anak' => true])
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @else
                                @include('admin::layouts.partials.tautan', ['item' => $item])
                            @endisset
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <button type="button" @click="ciut = ! ciut" :aria-label="ciut ? 'Lebarkan sidebar' : 'Ciutkan sidebar'"
                :class="{ 'lg:justify-center lg:px-0': ciut }"
                class="m-3 hidden h-10 shrink-0 items-center gap-3 rounded-lg px-3 text-slate-500 hover:bg-slate-100 hover:text-slate-900 lg:flex">
                <span class="transition-transform" :class="{ 'rotate-180': ciut }"><x-sisfo.ikon nama="chevron-double-left" /></span>
                <span :class="{ 'lg:hidden': ciut }">Ciutkan</span>
            </button>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col gap-4">
            <header class="print:hidden sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/70 bg-white/75 px-4 backdrop-blur-md lg:top-4 lg:rounded-2xl lg:border-0 lg:shadow-sm lg:ring-1 lg:ring-slate-200/70">
                <button type="button" @click="desktop() ? ciut = ! ciut : laci = true"
                    class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Buka/tutup menu">
                    <x-sisfo.ikon nama="bars-3" />
                </button>

                <div class="min-w-0">
                    <nav class="hidden items-center gap-1 text-xs text-slate-500 sm:flex" aria-label="Breadcrumb">
                        @foreach ($remah as $bagian)
                            @unless ($loop->first)
                                <x-sisfo.ikon nama="chevron-right" class="size-3 text-slate-400" />
                            @endunless
                            <span @class(['font-medium text-slate-700' => $loop->last])>{{ $bagian }}</span>
                        @endforeach
                    </nav>
                    <p class="truncate text-base font-bold text-slate-900">{{ end($remah) }}</p>
                </div>

                <span class="ml-auto inline-flex shrink-0 items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 text-xs font-bold uppercase tracking-wider text-rose-700 ring-1 ring-rose-200">
                    <x-sisfo.ikon nama="shield-check" class="size-4" />
                    <span class="hidden sm:inline">Admin Area</span>
                    <span class="sm:hidden">Admin</span>
                </span>

                <div class="flex items-center gap-1">
                    @foreach ($dropdownInfo as $dropdown)
                        <div x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape.window="buka = false" class="relative">
                            <button type="button" @click="buka = ! buka" :aria-expanded="buka" aria-label="{{ $dropdown['nama'] }}"
                                class="relative rounded-full p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                                <x-sisfo.ikon :nama="$dropdown['ikon']" class="size-6" />
                                <span class="absolute right-0.5 top-0.5 flex size-4 items-center justify-center rounded-full bg-rose-600 text-[10px] font-bold text-white ring-2 ring-white">{{ count($dropdown['isi']) }}</span>
                            </button>
                            <div x-show="buka" x-cloak x-transition.origin.top.right
                                class="absolute right-0 z-30 mt-2 w-72 overflow-hidden rounded-xl bg-white shadow-xl ring-1 ring-slate-200 sm:w-80">
                                <div class="flex items-center justify-between px-4 py-3">
                                    <p class="text-sm font-bold text-slate-900">{{ $dropdown['nama'] }}</p>
                                    <span class="rounded-full bg-utama-50 px-2 py-0.5 text-xs font-semibold text-utama-700">{{ count($dropdown['isi']) }} baru</span>
                                </div>
                                <ul class="max-h-80 divide-y divide-slate-100 overflow-y-auto border-t border-slate-100">
                                    @foreach ($dropdown['isi'] as $info)
                                        <li class="flex gap-3 px-4 py-3 text-sm hover:bg-slate-50">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $info['warna'] }}">
                                                <x-sisfo.ikon :nama="$info['ikon']" class="size-4" />
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block text-slate-800">{{ $info['judul'] }}</span>
                                                <span class="mt-0.5 block text-xs text-slate-500">{{ $info['waktu'] }}</span>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                                <p class="border-t border-slate-100 bg-slate-50 px-4 py-2 text-center text-xs text-slate-500">Contoh data, belum terhubung ke sistem.</p>
                            </div>
                        </div>
                    @endforeach

                    <div x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape.window="buka = false" class="relative ml-1">
                        <button type="button" @click="buka = ! buka" :aria-expanded="buka" aria-label="Menu akun" class="flex items-center gap-2 rounded-full p-1 pr-2 hover:bg-slate-100">
                            <x-sisfo.avatar :user="auth()->user()" />
                            <span class="hidden max-w-40 truncate text-sm font-semibold text-slate-700 md:inline">{{ auth()->user()->name }}</span>
                            <x-sisfo.ikon nama="chevron-down" class="hidden size-4 text-slate-400 md:block" />
                        </button>
                        <div x-show="buka" x-cloak x-transition.origin.top.right
                            class="absolute right-0 z-30 mt-2 w-60 overflow-hidden rounded-xl bg-white shadow-xl ring-1 ring-slate-200">
                            <div class="flex items-center gap-3 px-4 py-3">
                                <x-sisfo.avatar :user="auth()->user()" class="size-10" />
                                <div class="min-w-0 text-sm">
                                    <p class="truncate font-semibold text-slate-900">{{ auth()->user()->name }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ auth()->user()->username ?? auth()->user()->email }}</p>
                                </div>
                            </div>
                            <div class="border-t border-slate-100 p-1">
                                <a href="{{ route('saya.profil') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                    <x-sisfo.ikon nama="user-circle" /> Profil saya
                                </a>
                                <form method="POST" action="{{ route('saya.keluar') }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-rose-700 hover:bg-rose-50">
                                        <x-sisfo.ikon nama="arrow-right-start-on-rectangle" /> Keluar
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 px-4 pb-6 lg:px-0 print:p-0">
                {{ $slot }}
            </main>
        </div>
    </div>
</x-sisfo.dokumen>
