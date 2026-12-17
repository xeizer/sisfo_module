{{--
    Avatar pengguna. Sementara berupa inisial nama; foto profil menyusul di modul Saya.
    Pemakaian: <x-sisfo.avatar :user="auth()->user()" class="size-9" />
--}}
@props(['user'])
@php
    $inisial = collect(preg_split('/\s+/', trim((string) $user->name)))
        ->filter()
        ->take(2)
        ->map(fn (string $kata): string => mb_strtoupper(mb_substr($kata, 0, 1)))
        ->implode('') ?: '?';
@endphp
<span {{ $attributes->class('inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-utama-600 text-sm font-semibold text-white') }} title="{{ $user->name }}">{{ $inisial }}</span>
