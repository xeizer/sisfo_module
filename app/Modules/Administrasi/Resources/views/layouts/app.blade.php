{{-- Layout modul Administrasi: kerangka komponen sisfo.panel dengan label "Administrasi" (hijau). --}}
@php
    $kelompokMenu = [
        ['label' => 'Dokumen', 'menu' => [
            ['label' => 'Dokumen Cetak', 'ikon' => 'printer', 'route' => 'administrasi.beranda'],
            ['label' => 'Kalender Akademik', 'ikon' => 'calendar', 'route' => 'administrasi.kalender'],
        ]],
        ['label' => 'Pengaturan', 'menu' => [
            ['label' => 'Kop Surat', 'ikon' => 'document-text', 'route' => 'administrasi.kop-surat', 'izin' => \App\Modules\Administrasi\Enums\IzinAdministrasi::KelolaPengaturan->value],
            ['label' => 'Pejabat Sekolah', 'ikon' => 'users', 'route' => 'administrasi.penanda-tangan', 'izin' => \App\Modules\Administrasi\Enums\IzinAdministrasi::KelolaPengaturan->value],
        ]],
        ['label' => 'Sistem', 'menu' => [
            ['label' => 'Aplikasi Lain', 'ikon' => 'squares-2x2', 'anak' => [
                ['label' => 'Beranda Sekolah', 'url' => route('home')],
                ['label' => 'Saya', 'url' => route('saya.profil')],
                ['label' => 'Admin', 'url' => route('admin.beranda'), 'izin' => \App\Modules\Admin\Enums\IzinAdmin::AksesAdmin->value],
                ['label' => 'Sarana Prasarana', 'url' => route('sarpras.beranda'), 'izin' => \App\Modules\Sarpras\Enums\IzinSarpras::AksesSarpras->value],
                ...collect(config('sisfo.modul_segera', []))
                    ->map(fn (array $modul, string $kode): array => ['label' => $modul['nama'], 'url' => route('segera.'.$kode)])
                    ->values()
                    ->all(),
            ]],
        ]],
    ];
@endphp
<x-sisfo.dokumen :title="$title ?? null">
    <x-sisfo.panel :menu="$kelompokMenu" label="Administrasi" label-pendek="Adm" modul="Administrasi" warna-label="bg-emerald-50 text-emerald-700 ring-emerald-200"
        ikon-label="document-text" rute="administrasi.beranda" kunci-ciut="administrasi-sidebar-ciut">
        {{ $slot }}
    </x-sisfo.panel>
</x-sisfo.dokumen>
