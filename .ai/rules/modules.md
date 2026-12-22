---
paths:
  - 'app/Modules/**/*.blade.php'
---

# Modules

## Pakai wire:navigate untuk link di dalam modul yang sama
Link antar-halaman di dalam satu modul (subdomain yang sama, misalnya saya.* → saya.*) wajib memakai `wire:navigate`.
Link ke modul/subdomain lain (termasuk Home) tetap link biasa tanpa `wire:navigate`, karena navigasi SPA Livewire hanya berlaku untuk origin yang sama.
Form POST (misalnya keluar) dan link unduhan/file tidak memakai `wire:navigate`.

## Setiap modul punya layout sendiri, disusun dari komponen x-sisfo.*
Setiap modul (termasuk modul baru) wajib punya layout sendiri di `app/Modules/{Modul}/Resources/views/layouts/`, dengan menu khusus modul itu.
Bagian yang sama di semua modul (head + Tailwind CDN + @livewireStyles/@livewireScripts, notifikasi flash, menu akun) jangan disalin; pakai komponen bersama `<x-sisfo.*>` di `resources/views/components/sisfo/`.
Perubahan tampilan dasar dilakukan di komponen bersama, bukan di tiap layout.

## Semua notifikasi memakai toast
Semua notifikasi (berhasil, peringatan, gagal) ditampilkan lewat toast bersama, bukan kotak pesan di dalam halaman.
Dari Livewire: `$this->dispatch('toast', pesan: '...')`; tambahkan `jenis: 'peringatan'` atau `jenis: 'gagal'` untuk kondisi yang perlu perhatian atau kegagalan (keduanya tetap tampil sampai ditutup). Dari Alpine: `$dispatch('toast', { pesan: '...' })`. Setelah redirect: flash session `status`, `peringatan`, atau `gagal`.
Toast sudah terpasang otomatis lewat `<x-sisfo.dokumen>` di semua halaman ber-Livewire; jangan memasangnya lagi di layout modul, jangan membuat komponen toast sendiri, dan jangan menambah properti `$pesan` beserta kotak pesannya.
Yang tetap di dalam halaman karena berupa data atau aksi, bukan notifikasi: galat validasi per isian, tabel/daftar hasil (mis. password akun baru, ringkasan sinkron, riwayat), keadaan kosong, dan panel yang memuat tombol tindak lanjut (mis. rem pengaman sinkron).
