{{-- Layout modul Sarpras: kerangka komponen sisfo.panel dengan label "Sarpras" (kuning). --}}
@php
    $kelompokMenu = [
        ['label' => 'Inventaris', 'menu' => [
            ['label' => 'Daftar Barang', 'ikon' => 'cube', 'route' => 'sarpras.beranda'],
            ['label' => 'Impor Excel', 'ikon' => 'arrow-up-tray', 'route' => 'sarpras.impor', 'izin' => \App\Modules\Sarpras\Enums\IzinSarpras::Impor->value],
        ]],
        ['label' => 'Referensi', 'menu' => [
            ['label' => 'Kategori & Lokasi', 'ikon' => 'tag', 'route' => 'sarpras.referensi'],
            ['label' => 'Pengaturan Sarpras', 'ikon' => 'adjustments-horizontal', 'route' => 'sarpras.pengaturan', 'izin' => \App\Modules\Sarpras\Enums\IzinSarpras::KelolaReferensi->value],
        ]],
        ['label' => 'Sistem', 'menu' => [
            ['label' => 'Aplikasi Lain', 'ikon' => 'squares-2x2', 'anak' => [
                ['label' => 'Beranda Sekolah', 'url' => route('home')],
                ['label' => 'Saya', 'url' => route('saya.profil')],
                ['label' => 'Admin', 'url' => route('admin.beranda'), 'izin' => \App\Modules\Admin\Enums\IzinAdmin::AksesAdmin->value],
                ['label' => 'Administrasi', 'url' => route('administrasi.beranda'), 'izin' => \App\Modules\Administrasi\Enums\IzinAdministrasi::AksesAdministrasi->value],
                ...collect(config('sisfo.modul_segera', []))
                    ->map(fn (array $modul, string $kode): array => ['label' => $modul['nama'], 'url' => route('segera.'.$kode)])
                    ->values()
                    ->all(),
            ]],
        ]],
    ];
@endphp
<x-sisfo.dokumen :title="$title ?? null">
    <x-sisfo.panel :menu="$kelompokMenu" label="Sarpras" label-pendek="Sarpras" modul="Sarana Prasarana" warna-label="bg-amber-50 text-amber-700 ring-amber-200"
        ikon-label="cube" rute="sarpras.beranda" kunci-ciut="sarpras-sidebar-ciut">
        {{ $slot }}
    </x-sisfo.panel>
</x-sisfo.dokumen>
