<?php

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Admin\Services\PembuatAkun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar pengguna: cari, filter, aktif/nonaktif, reset password, dan atur admin.
 * Super-admin tidak pernah tampil maupun bisa dimuat dari halaman ini.
 */
new #[Layout('admin::layouts.app')] #[Title('Pengguna')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $jenis = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $role = '';

    /** Password hasil reset, ditampilkan sekali lalu dibuang. */
    public ?string $passwordBaru = null;

    public ?string $passwordUntuk = null;


    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'jenis', 'status', 'role'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function pengguna(): LengthAwarePaginator
    {
        $this->authorize('viewAny', User::class);

        $cari = trim($this->cari);

        return User::query()
            ->tanpaSuperAdmin()
            ->with(['roles', 'gtk:ptk_id,aktif', 'siswa:peserta_didik_id,aktif'])
            ->when($cari !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('username', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('email', "%{$cari}%", caseSensitive: false)))
            ->when($this->jenis === 'gtk', fn (Builder $query) => $query->whereNotNull('ptk_id'))
            ->when($this->jenis === 'siswa', fn (Builder $query) => $query->whereNotNull('peserta_didik_id'))
            ->when($this->jenis === 'lainnya', fn (Builder $query) => $query->whereNull('ptk_id')->whereNull('peserta_didik_id'))
            ->when($this->status === 'aktif', fn (Builder $query) => $query->where('aktif', true))
            ->when($this->status === 'nonaktif', fn (Builder $query) => $query->where('aktif', false))
            ->when(Peran::tryFrom($this->role), fn (Builder $query, Peran $peran) => $query->role($peran->value))
            ->when($this->role === 'tanpa', fn (Builder $query) => $query->doesntHave('roles'))
            ->orderBy('name')
            ->paginate(25);
    }

    public function ubahStatus(int $userId): void
    {
        $target = $this->muatPengguna($userId);
        $this->authorize('kelola', $target);

        $target->update(['aktif' => ! $target->aktif]);

        $this->dispatch('toast', pesan: $target->aktif
            ? "Akun {$target->name} diaktifkan."
            : "Akun {$target->name} dinonaktifkan dan tidak bisa login.");
    }

    public function resetPassword(int $userId, PembuatAkun $pembuatAkun): void
    {
        $target = $this->muatPengguna($userId);
        $this->authorize('kelola', $target);

        $password = $pembuatAkun->buatPassword();

        $target->update(['password' => $password, 'wajib_ganti_password' => true]);

        $this->passwordBaru = $password;
        $this->passwordUntuk = $target->name;
    }

    public function aturAdmin(int $userId): void
    {
        $target = $this->muatPengguna($userId);
        $this->authorize('aturAdmin', $target);

        if ($target->hasRole(Peran::Admin->value)) {
            $target->removeRole(Peran::Admin->value);
            $this->dispatch('toast', pesan: "{$target->name} tidak lagi menjadi admin.");
        } else {
            $target->assignRole(Peran::Admin->value);
            $this->dispatch('toast', pesan: "{$target->name} sekarang menjadi admin.");
        }
    }

    public function tutupPassword(): void
    {
        $this->passwordBaru = null;
        $this->passwordUntuk = null;
    }

    /**
     * ID datang dari browser: selalu muat ulang dari database, tanpa super-admin.
     */
    private function muatPengguna(int $userId): User
    {
        return User::query()->tanpaSuperAdmin()->findOrFail($userId);
    }

};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Pengguna</h1>
            <p class="mt-1 text-sm text-slate-500">Akun yang bisa login ke Sisfo. Akun GTK dan siswa dibuat dari data Master.</p>
        </div>
        <span class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-slate-600 ring-1 ring-slate-200">{{ number_format($this->pengguna->total(), 0, ',', '.') }} pengguna</span>
    </div>

    @if ($passwordBaru)
        <div class="rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200" role="alert"
            x-data="{ tersalin: false, salin() { navigator.clipboard?.writeText(@js($passwordBaru)).then(() => this.tersalin = true) } }">
            <p class="text-sm font-semibold text-amber-900">Password baru untuk {{ $passwordUntuk }}</p>
            <p class="mt-1 text-sm text-amber-800">Catat atau salin sekarang. Password ini hanya ditampilkan sekali dan pengguna wajib menggantinya saat login.</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <code class="select-all rounded-lg bg-white px-4 py-2 font-mono text-lg font-bold tracking-widest text-slate-900 ring-1 ring-amber-200">{{ $passwordBaru }}</code>
                <button type="button" x-show="navigator.clipboard" @click="salin()" class="rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700">
                    <span x-show="! tersalin">Salin</span><span x-show="tersalin" x-cloak>Tersalin ✓</span>
                </button>
                <button type="button" wire:click="tutupPassword" class="rounded-lg px-3 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-100">Selesai, tutup</button>
            </div>
        </div>
    @endif


    <div class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 md:grid-cols-[1fr_auto_auto_auto]">
        <label class="sr-only" for="cari">Cari pengguna</label>
        <input id="cari" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama, username, atau email..."
            class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">

        <label class="sr-only" for="jenis">Jenis</label>
        <select id="jenis" wire:model.live="jenis" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua jenis</option>
            <option value="gtk">GTK</option>
            <option value="siswa">Siswa</option>
            <option value="lainnya">Lainnya</option>
        </select>

        <label class="sr-only" for="status">Status</label>
        <select id="status" wire:model.live="status" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua status</option>
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
        </select>

        <label class="sr-only" for="role">Role</label>
        <select id="role" wire:model.live="role" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua role</option>
            @foreach (Peran::cases() as $peran)
                <option value="{{ $peran->value }}">{{ $peran->label() }}</option>
            @endforeach
            <option value="tanpa">Tanpa role</option>
        </select>
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div wire:loading.flex wire:target="cari,jenis,status,role,gotoPage,nextPage,previousPage"
            class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if ($this->pengguna->isEmpty())
            <div class="px-6 py-16 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-sisfo.ikon nama="users" class="size-6" />
                </span>
                @if ($cari !== '' || $jenis !== '' || $status !== '' || $role !== '')
                    <p class="mt-3 font-semibold text-slate-800">Tidak ada pengguna yang cocok</p>
                    <p class="mt-1 text-sm text-slate-500">Coba ubah kata kunci atau filter.</p>
                @else
                    <p class="mt-3 font-semibold text-slate-800">Belum ada pengguna</p>
                    <p class="mt-1 text-sm text-slate-500">Akun GTK dan siswa akan muncul di sini setelah dibuat dari data Master.</p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">Jenis</th>
                            <th scope="col" class="px-4 py-3">Role</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Login terakhir</th>
                            <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->pengguna as $akun)
                            @php
                                $jenisAkun = $akun->ptk_id ? 'GTK' : ($akun->peserta_didik_id ? 'Siswa' : 'Lainnya');
                                $masterNonaktif = ($akun->ptk_id && $akun->gtk?->aktif !== true) || ($akun->peserta_didik_id && $akun->siswa?->aktif !== true);
                            @endphp
                            <tr wire:key="akun-{{ $akun->id }}" class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <x-sisfo.avatar :user="$akun" class="size-9" />
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-900">{{ $akun->name }}</p>
                                            <p class="truncate text-xs text-slate-500">{{ $akun->username ?? $akun->email ?? '—' }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $jenisAkun }}</td>
                                <td class="px-4 py-3">
                                    @forelse ($akun->roles as $peranAkun)
                                        <span class="rounded-full bg-utama-50 px-2.5 py-0.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200">{{ Peran::tryFrom($peranAkun->name)?->label() ?? $peranAkun->name }}</span>
                                    @empty
                                        <span class="text-slate-400">—</span>
                                    @endforelse
                                </td>
                                <td class="px-4 py-3">
                                    @if (! $akun->aktif)
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Nonaktif</span>
                                    @elseif ($masterNonaktif)
                                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-200" title="Data GTK/siswa di Master sudah nonaktif, akun tidak bisa login">Data Master nonaktif</span>
                                    @else
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">Aktif</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">
                                    {{ $akun->terakhir_login_at?->timezone(config('sisfo.zona_waktu'))->translatedFormat('d M Y, H:i') ?? 'Belum pernah' }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <div class="inline-flex flex-wrap justify-end gap-1">
                                        @can('kelola', $akun)
                                            <button type="button"
                                                @if ($akun->aktif)
                                                    x-on:click="$dispatch('konfirmasi', {
                                                        judul: 'Nonaktifkan akun?',
                                                        pesan: @js($akun->name.' tidak akan bisa login sampai akunnya diaktifkan lagi.'),
                                                        tombol: 'Ya, nonaktifkan',
                                                        bahaya: true,
                                                        aksi: () => $wire.ubahStatus({{ $akun->id }}),
                                                    })"
                                                @else
                                                    x-on:click="$dispatch('konfirmasi', {
                                                        judul: 'Aktifkan kembali akun?',
                                                        pesan: @js($akun->name.' bisa login lagi dengan password yang terakhir dipakai.'),
                                                        tombol: 'Ya, aktifkan',
                                                        aksi: () => $wire.ubahStatus({{ $akun->id }}),
                                                    })"
                                                @endif
                                                wire:loading.attr="disabled" wire:target="ubahStatus({{ $akun->id }})"
                                                class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100 disabled:opacity-50">
                                                <span wire:loading.remove wire:target="ubahStatus({{ $akun->id }})">{{ $akun->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                                <span wire:loading wire:target="ubahStatus({{ $akun->id }})">Memproses...</span>
                                            </button>
                                            <button type="button"
                                                x-on:click="$dispatch('konfirmasi', {
                                                    judul: 'Reset password?',
                                                    pesan: @js('Password '.$akun->name.' diganti dengan password baru. Password lama tidak bisa dipakai lagi.'),
                                                    tombol: 'Ya, reset password',
                                                    bahaya: true,
                                                    aksi: () => $wire.resetPassword({{ $akun->id }}),
                                                })"
                                                wire:loading.attr="disabled" wire:target="resetPassword({{ $akun->id }})"
                                                class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100 disabled:opacity-50">
                                                <span wire:loading.remove wire:target="resetPassword({{ $akun->id }})">Reset password</span>
                                                <span wire:loading wire:target="resetPassword({{ $akun->id }})">Memproses...</span>
                                            </button>
                                        @endcan
                                        @can('aturAdmin', $akun)
                                            @php $sudahAdmin = $akun->hasRole(Peran::Admin->value); @endphp
                                            <button type="button"
                                                @if ($sudahAdmin)
                                                    x-on:click="$dispatch('konfirmasi', {
                                                        judul: 'Cabut status admin?',
                                                        pesan: @js($akun->name.' tidak lagi bisa membuka halaman Admin.'),
                                                        tombol: 'Ya, cabut admin',
                                                        bahaya: true,
                                                        aksi: () => $wire.aturAdmin({{ $akun->id }}),
                                                    })"
                                                @else
                                                    x-on:click="$dispatch('konfirmasi', {
                                                        judul: 'Jadikan admin?',
                                                        pesan: @js($akun->name.' akan menjadi admin dan bisa mengelola pengguna lain.'),
                                                        tombol: 'Ya, jadikan admin',
                                                        aksi: () => $wire.aturAdmin({{ $akun->id }}),
                                                    })"
                                                @endif
                                                wire:loading.attr="disabled" wire:target="aturAdmin({{ $akun->id }})"
                                                @class([
                                                    'rounded-lg px-2.5 py-1.5 text-xs font-semibold ring-1 disabled:opacity-50',
                                                    'text-rose-700 ring-rose-200 hover:bg-rose-50' => $sudahAdmin,
                                                    'text-utama-700 ring-utama-200 hover:bg-utama-50' => ! $sudahAdmin,
                                                ])>
                                                <span wire:loading.remove wire:target="aturAdmin({{ $akun->id }})">{{ $sudahAdmin ? 'Cabut admin' : 'Jadikan admin' }}</span>
                                                <span wire:loading wire:target="aturAdmin({{ $akun->id }})">Memproses...</span>
                                            </button>
                                        @endcan
                                        @cannot('kelola', $akun)
                                            @cannot('aturAdmin', $akun)
                                                <span class="text-xs text-slate-400">{{ $akun->is(auth()->user()) ? 'Akun Anda' : 'Dikelola super-admin' }}</span>
                                            @endcannot
                                        @endcannot
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->pengguna->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">
                    {{ $this->pengguna->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
