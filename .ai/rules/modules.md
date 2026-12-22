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

## Notifikasi dalam halaman untuk pesan penting, toast untuk konfirmasi singkat
Pesan yang penting, panjang, perlu tindak lanjut, atau berisi kegagalan tetap ditampilkan di dalam halaman (properti `$pesan`/`$pesanGagal` atau flash session `status`/`peringatan` lewat `<x-sisfo.notifikasi />`), karena harus bisa dibaca sampai selesai.
Toast hanya untuk konfirmasi singkat atas aksi kecil (mis. urutan diubah, disalin, status diaktifkan): `$this->dispatch('toast', pesan: '...')` dari Livewire atau `$dispatch('toast', { pesan: '...' })` dari Alpine; jenis `peringatan` opsional.
Toast sudah terpasang otomatis lewat `<x-sisfo.dokumen>` di semua halaman ber-Livewire; jangan memasangnya lagi di layout modul dan jangan membuat komponen toast sendiri.
Jangan mengubah notifikasi dalam halaman yang sudah ada menjadi toast, dan jangan menampilkan pesan yang sama di kedua tempat.
