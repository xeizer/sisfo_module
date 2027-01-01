{{-- Layout modul Admin: kerangka komponen sisfo.panel dengan label "Admin Area" dan dropdown contoh di bar atas. --}}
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
                ['label' => 'Administrasi', 'url' => route('administrasi.beranda'), 'izin' => \App\Modules\Administrasi\Enums\IzinAdministrasi::AksesAdministrasi->value],
                ['label' => 'Sarana Prasarana', 'url' => route('sarpras.beranda'), 'izin' => \App\Modules\Sarpras\Enums\IzinSarpras::AksesSarpras->value],
                ...collect(config('sisfo.modul_segera', []))
                    ->map(fn (array $modul, string $kode): array => ['label' => $modul['nama'], 'url' => route('segera.'.$kode)])
                    ->values()
                    ->all(),
            ]],
        ]],
    ];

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
    <x-sisfo.panel :menu="$kelompokMenu" label="Admin Area" label-pendek="Admin" warna-label="bg-rose-50 text-rose-700 ring-rose-200"
        ikon-label="shield-check" rute="admin.beranda" kunci-ciut="admin-sidebar-ciut">
        <x-slot:aksiAtas>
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
        </x-slot:aksiAtas>

        {{ $slot }}
    </x-sisfo.panel>
</x-sisfo.dokumen>
