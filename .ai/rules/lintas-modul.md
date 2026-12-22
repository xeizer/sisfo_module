---
paths:
  - 'app/Modules/**'
  - 'database/factories/**'
  - 'tests/**'
---

# Lintas modul

## Membaca data modul lain boleh, menulis hanya oleh modul pemilik
Modul boleh membaca data modul lain lewat model atau service milik modul pemiliknya (mis. Home membaca Master, Home membaca prestasi Kesiswaan).
Hanya modul pemilik yang membuat, mengubah, atau menghapus data di tabelnya; modul lain tidak menulis ke tabel milik modul lain.
Pengecualian: Master tidak punya halaman sendiri, jadi datanya ditulis lewat Admin, yaitu sinkron Dapodik dan halaman Data Master (khusus isian lokal seperti gelar GTK dan kelompok jurusan).
Kalau modul lain perlu mengubah data, tambahkan aksi/service di modul pemilik dan panggil itu, jangan menulis langsung ke tabelnya.

## Relasi ke tabel modul lain tanpa hapus berantai
Foreign key ke tabel modul lain (mis. prestasi → siswa di Master, berita → users) boleh, tetapi jangan pakai `cascadeOnDelete`.
Pakai `nullOnDelete` (kolom nullable) atau `restrictOnDelete`, supaya sinkron Dapodik atau penghapusan di modul lain tidak ikut menghapus data modul ini.

## Halaman, route, migration, dan izin tetap milik modul masing-masing
Setiap modul memuat migration, route, view, dan komponen Livewire-nya sendiri lewat ServiceProvider modulnya. Jangan menaruh halaman modul A di folder modul B.
Nama izin diawali nama modul pemiliknya (mis. `admin.*`, `home.*`). Link ke modul lain memakai `route()` biasa tanpa `wire:navigate`.

## Tidak boleh saling bergantung melingkar
Master tidak bergantung pada modul mana pun. Home hanya membaca modul lain, tidak ada modul yang bergantung pada Home.
Kalau dua modul saling membutuhkan, pindahkan bagian bersama ke Master atau ke kode bersama di `app/`, bukan saling memanggil.
