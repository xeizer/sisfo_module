{{--
    Kerangka panel bersama untuk modul berlogin (Admin, Administrasi, dst.): sidebar melayang yang bisa diciutkan,
    bar atas (breadcrumb otomatis, label modul, menu akun), dan konten.
    Props: menu (kelompok menu; item boleh punya 'izin' + 'izinModel'), label/labelPendek/warnaLabel/ikonLabel (label modul di bar atas),
    modul (awal breadcrumb, bawaan labelPendek), rute (route beranda modul), kunciCiut (kunci localStorage status ciut sidebar). Slot opsional: aksiAtas (tombol tambahan di bar atas).
--}}
@props(['menu', 'label', 'labelPendek' => null, 'modul' => null, 'warnaLabel', 'ikonLabel', 'rute', 'kunciCiut'])
@php
    // Sembunyikan menu (dan submenu) yang tidak boleh dibuka pengguna ini.
    $bolehDibuka = fn (array $item): bool => ! isset($item['izin']) || auth()->user()->can($item['izin'], $item['izinModel'] ?? []);
    foreach ($menu as $i => $kelompok) {
        $menu[$i]['menu'] = array_values(array_filter($kelompok['menu'], $bolehDibuka));
        foreach ($menu[$i]['menu'] as $j => $item) {
            if (isset($item['anak'])) {
                $menu[$i]['menu'][$j]['anak'] = array_values(array_filter($item['anak'], $bolehDibuka));
            }
        }
    }
    $menu = array_values(array_filter($menu, fn (array $kelompok): bool => $kelompok['menu'] !== []));

    // Breadcrumb otomatis: cari menu (atau submenu) yang cocok dengan route aktif.
    $remah = [$modul ?? $labelPendek ?? $label];
    foreach ($menu as $kelompok) {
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

@endphp
    <div x-data="{
            ciut: $persist(false).as(@js($kunciCiut)),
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
                <a href="{{ route($rute) }}" wire:navigate class="flex min-w-0 items-center gap-3">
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

            <nav class="flex-1 overflow-y-auto px-3 pb-4" aria-label="Menu {{ $label }}">
                @foreach ($menu as $kelompok)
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
                                                @include('components.sisfo.panel-tautan', ['item' => $anak, 'anak' => true])
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- Submenu melayang saat sidebar diciutkan (desktop) --}}
                                    <div x-show="terbang" x-cloak x-transition.opacity x-anchor.right-start.fixed="$refs.pemicu" class="z-50 pl-3">
                                        <div class="max-h-[70vh] w-60 space-y-0.5 overflow-y-auto rounded-xl bg-white p-2 shadow-xl ring-1 ring-slate-200">
                                            <p class="px-3 pb-1 pt-1.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">{{ $item['label'] }}</p>
                                            @foreach ($item['anak'] as $anak)
                                                @include('components.sisfo.panel-tautan', ['item' => $anak, 'anak' => true])
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @else
                                @include('components.sisfo.panel-tautan', ['item' => $item])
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

                <span @class(['ml-auto inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wider ring-1', $warnaLabel])>
                    <x-sisfo.ikon :nama="$ikonLabel" class="size-4" />
                    <span class="hidden sm:inline">{{ $label }}</span>
                    <span class="sm:hidden">{{ $labelPendek ?? $label }}</span>
                </span>

                <div class="flex items-center gap-1">
                    {{ $aksiAtas ?? '' }}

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
