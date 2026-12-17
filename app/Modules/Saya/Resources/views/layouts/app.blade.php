{{-- Layout modul Saya untuk pengguna yang sudah login. --}}
<x-sisfo.dokumen :title="$title ?? null">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-4 py-3">
            <div class="flex items-center gap-6">
                <a href="{{ route('home') }}" class="font-semibold text-slate-900">{{ \App\Models\Pengaturan::namaLengkap() }}</a>

                <nav class="flex items-center gap-4 text-sm">
                    @foreach (['saya.profil' => 'Profil', 'saya.ganti-password' => 'Ganti password'] as $namaRoute => $label)
                        <a href="{{ route($namaRoute) }}" wire:navigate
                            @class([
                                'hover:text-slate-900',
                                'font-medium text-sky-700' => request()->routeIs($namaRoute),
                                'text-slate-600' => ! request()->routeIs($namaRoute),
                            ])>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>

            <x-sisfo.menu-akun />
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-6">
        <x-sisfo.notifikasi />

        {{ $slot }}
    </main>
</x-sisfo.dokumen>
