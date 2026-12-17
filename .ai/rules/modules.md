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
