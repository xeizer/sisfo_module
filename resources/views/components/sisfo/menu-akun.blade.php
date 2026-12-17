{{--
    Menu akun bersama: nama pengguna (ke profil di modul Saya) dan tombol keluar,
    atau tombol Masuk untuk tamu. Link lintas modul, jadi tanpa wire:navigate.
--}}
@auth
    <div {{ $attributes->class('flex items-center gap-3 text-sm') }}>
        <a href="{{ route('saya.profil') }}" class="text-slate-700 hover:text-slate-900">{{ auth()->user()->name }}</a>
        <form method="POST" action="{{ route('saya.keluar') }}">
            @csrf
            <button type="submit" class="rounded-md border border-slate-300 px-3 py-1 text-slate-700 hover:bg-slate-50">Keluar</button>
        </form>
    </div>
@else
    <a href="{{ route('saya.login') }}" {{ $attributes->class('rounded-md bg-sky-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-700') }}>Masuk</a>
@endauth
