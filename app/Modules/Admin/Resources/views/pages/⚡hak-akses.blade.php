<?php

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Admin\Services\PembuatAkun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Hak akses: role, izin per role, dan anggota role. Hanya pemegang izin kelola hak akses
 * (praktiknya super-admin). Izin sendiri dibuat lewat migration modul, bukan dari sini.
 * Super-admin tidak pernah tampil maupun bisa ditambahkan sebagai anggota.
 */
new #[Layout('admin::layouts.app')] #[Title('Hak Akses')] class extends Component
{
    use WithPagination;

    private const string GUARD = 'web';

    public string $namaBaru = '';

    /** ID role yang sedang dibuka di panel. */
    public ?int $dipilih = null;

    public string $namaEdit = '';

    /** @var list<string> */
    public array $izinDipilih = [];

    public string $cariAnggota = '';


    public function mount(): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);
    }

    /**
     * @return Collection<int, Role>
     */
    #[Computed]
    public function daftarRole(): Collection
    {
        return Role::query()
            ->where('guard_name', self::GUARD)
            ->withCount('permissions')
            ->withCount(['users' => fn ($query) => $query->whereNull('super_admin_slot')])
            ->orderBy('name')
            ->get();
    }

    /**
     * Izin dikelompokkan per modul dengan label dari enum (config sisfo.izin).
     * Izin di database yang tidak dikenal kode masuk kelompok "Lainnya".
     *
     * @return array<string, list<array{nama: string, label: string, keterangan: ?string, sensitif: bool}>>
     */
    #[Computed]
    public function kelompokIzin(): array
    {
        $diDatabase = Permission::query()->where('guard_name', self::GUARD)->orderBy('name')->pluck('name');
        $dikenal = [];
        $kelompok = [];

        foreach (config('sisfo.izin', []) as $modul => $enum) {
            foreach ($enum::cases() as $izin) {
                $dikenal[] = $izin->value;

                if ($diDatabase->contains($izin->value)) {
                    $kelompok[$modul][] = [
                        'nama' => $izin->value,
                        'label' => $izin->label(),
                        'keterangan' => $izin->keterangan(),
                        'sensitif' => $izin->sensitif(),
                    ];
                }
            }
        }

        foreach ($diDatabase->diff($dikenal) as $nama) {
            $kelompok['Lainnya'][] = ['nama' => $nama, 'label' => $nama, 'keterangan' => null, 'sensitif' => false];
        }

        return $kelompok;
    }

    #[Computed]
    public function role(): ?Role
    {
        return $this->dipilih ? Role::query()->where('guard_name', self::GUARD)->find($this->dipilih) : null;
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function anggota(): LengthAwarePaginator
    {
        return User::query()
            ->tanpaSuperAdmin()
            ->role($this->role?->name ?? '__tidak_ada__')
            ->orderBy('name')
            ->paginate(10, ['id', 'name', 'username', 'email', 'aktif'], 'anggota');
    }

    /**
     * Calon anggota: cocok dengan pencarian dan belum memegang role ini.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function calonAnggota(): Collection
    {
        $cari = trim($this->cariAnggota);

        if (! $this->role || mb_strlen($cari) < 2) {
            return new Collection;
        }

        return User::query()
            ->tanpaSuperAdmin()
            ->withoutRole($this->role->name)
            ->where(fn ($query) => $query
                ->whereLike('name', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('username', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('email', "%{$cari}%", caseSensitive: false))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'username', 'email']);
    }

    protected function labelRole(Role $role): string
    {
        return Peran::tryFrom($role->name)?->label() ?? $role->name;
    }

    protected function roleSistem(Role $role): bool
    {
        return Peran::tryFrom($role->name) !== null;
    }

    /**
     * Jumlah akun GTK/siswa yang akan diperiksa oleh "terapkan role otomatis".
     */
    #[Computed]
    public function jumlahAkunMaster(): int
    {
        return User::query()
            ->tanpaSuperAdmin()
            ->where(fn ($query) => $query->whereNotNull('ptk_id')->orWhereNotNull('peserta_didik_id'))
            ->count();
    }

    public function terapkanPeranOtomatis(PembuatAkun $pembuatAkun): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $hasil = $pembuatAkun->terapkanPeranOtomatis();

        unset($this->daftarRole);
        $this->dispatch('toast', pesan: "Role otomatis diterapkan: {$hasil['diperiksa']} akun diperiksa, {$hasil['ditambah']} akun mendapat role baru"
            .($hasil['dilewati'] > 0 ? ", {$hasil['dilewati']} dilewati karena data Master-nya nonaktif atau tidak ada" : '').'.');
    }

    public function buatRole(): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $nama = $this->validasiNama('namaBaru', $this->namaBaru);
        $role = Role::create(['name' => $nama, 'guard_name' => self::GUARD]);

        $this->namaBaru = '';
        unset($this->daftarRole);
        $this->buka($role->id);
        $this->dispatch('toast', pesan: "Role {$nama} dibuat. Pilih izinnya di panel kanan.");
    }

    public function buka(int $roleId): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $role = $this->muatRole($roleId);

        $this->dipilih = $role->id;
        $this->namaEdit = $this->labelRole($role);
        $this->izinDipilih = $role->permissions()->pluck('name')->all();
        $this->cariAnggota = '';
        $this->resetValidation();
        $this->resetPage('anggota');
        unset($this->role, $this->anggota, $this->calonAnggota);
    }

    public function tutup(): void
    {
        $this->dipilih = null;
    }

    public function gantiNama(): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $role = $this->muatRole($this->dipilih);
        $this->tolakRoleSistem($role, 'namaEdit');

        $nama = $this->validasiNama('namaEdit', $this->namaEdit, $role->id);
        $role->update(['name' => $nama]);

        unset($this->daftarRole, $this->role);
        $this->dispatch('toast', pesan: "Nama role diganti menjadi {$nama}.");
    }

    public function simpanIzin(): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $role = $this->muatRole($this->dipilih);

        $this->validate([
            'izinDipilih' => ['array'],
            'izinDipilih.*' => ['string', 'distinct'],
        ]);

        // Nama izin datang dari browser: hanya izin yang benar-benar ada yang diterima.
        $ada = Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $this->izinDipilih)->pluck('name');

        if ($ada->count() !== count($this->izinDipilih)) {
            throw ValidationException::withMessages(['izinDipilih' => 'Ada izin yang tidak dikenal. Muat ulang halaman lalu coba lagi.']);
        }

        $role->syncPermissions($ada->all());

        unset($this->daftarRole);
        $this->dispatch('toast', pesan: 'Izin role '.$this->labelRole($role).' disimpan ('.$ada->count().' izin). Berlaku pada halaman berikutnya yang dibuka anggotanya.');
    }

    public function tambahAnggota(int $userId): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $role = $this->muatRole($this->dipilih);
        $user = User::query()->tanpaSuperAdmin()->findOrFail($userId);

        $user->assignRole($role);

        $this->cariAnggota = '';
        unset($this->daftarRole, $this->anggota, $this->calonAnggota);
        $this->dispatch('toast', pesan: "{$user->name} ditambahkan ke role ".$this->labelRole($role).'.');
    }

    public function keluarkan(int $userId): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $role = $this->muatRole($this->dipilih);
        $user = User::query()->tanpaSuperAdmin()->findOrFail($userId);

        $user->removeRole($role);

        unset($this->daftarRole, $this->anggota, $this->calonAnggota);
        $this->dispatch('toast', pesan: "{$user->name} dikeluarkan dari role ".$this->labelRole($role).'.');
    }

    public function hapusRole(): void
    {
        $this->authorize(IzinAdmin::KelolaHakAkses->value);

        $role = $this->muatRole($this->dipilih);
        $this->tolakRoleSistem($role, 'namaEdit');

        $nama = $role->name;
        $role->delete();

        $this->dipilih = null;
        unset($this->daftarRole, $this->role);
        $this->dispatch('toast', pesan: "Role {$nama} dihapus.");
    }

    /**
     * ID datang dari browser: selalu muat ulang dari database.
     */
    private function muatRole(?int $roleId): Role
    {
        return Role::query()->where('guard_name', self::GUARD)->findOrFail($roleId);
    }

    private function tolakRoleSistem(Role $role, string $kolom): void
    {
        if ($this->roleSistem($role)) {
            throw ValidationException::withMessages([$kolom => 'Role sistem tidak bisa diganti nama atau dihapus.']);
        }
    }

    private function validasiNama(string $kolom, string $nilai, ?int $kecualiId = null): string
    {
        $nama = preg_replace('/\s+/', ' ', trim($nilai));

        validator([$kolom => $nama], [
            $kolom => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\pL\pN][\pL\pN .\-\/]*$/u'],
        ], [
            "{$kolom}.regex" => 'Nama role hanya boleh berisi huruf, angka, spasi, titik, tanda hubung, dan garis miring.',
        ], [$kolom => 'nama role'])->validate();

        // Nama tidak boleh sama dengan kode maupun label role sistem (mis. "wali-kelas" atau "Wali Kelas").
        $bentrok = Peran::cocokDengan($nama) !== null
            || Role::query()
                ->where('guard_name', self::GUARD)
                ->when($kecualiId, fn ($query) => $query->whereKeyNot($kecualiId))
                ->whereLike('name', $nama, caseSensitive: false)
                ->exists();

        if ($bentrok) {
            throw ValidationException::withMessages([$kolom => "Role dengan nama {$nama} sudah ada."]);
        }

        return $nama;
    }
};
?>

<div class="space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Hak Akses</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-500">Atur role, izin tiap role, dan siapa yang memegangnya. Satu pengguna boleh punya beberapa role; izinnya digabung. Izin baru muncul di sini saat modulnya dipasang.</p>
    </div>


    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-utama-50/60 p-4 ring-1 ring-utama-100">
        <div class="max-w-2xl text-sm">
            <p class="font-semibold text-slate-900">Role otomatis dari Dapodik</p>
            <p class="mt-0.5 text-slate-600">Akun baru otomatis mendapat role: siswa → Siswa; guru → Guru (+ Guru BK untuk jabatan Bimbingan Konseling); kepala sekolah → Kepala Sekolah + Guru; tenaga kependidikan → Tata Usaha. Role lain diberikan manual. Untuk akun yang dibuat sebelum aturan ini, jalankan tombol di samping (hanya menambah role, tidak mencabut).</p>
        </div>
        <button type="button" @disabled($this->jumlahAkunMaster === 0)
            x-on:click="$dispatch('konfirmasi', {
                judul: 'Terapkan role otomatis?',
                pesan: 'Role otomatis diberikan ke akun GTK dan siswa lama. Role yang sudah ada tidak dicabut.',
                tombol: 'Ya, terapkan',
                rincian: @js([['Akun', number_format($this->jumlahAkunMaster, 0, ',', '.')]]),
                aksi: () => $wire.terapkanPeranOtomatis(),
            })"
            wire:loading.attr="disabled" wire:target="terapkanPeranOtomatis"
            class="shrink-0 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
            <span wire:loading.remove wire:target="terapkanPeranOtomatis">Terapkan ke {{ number_format($this->jumlahAkunMaster, 0, ',', '.') }} akun lama</span>
            <span wire:loading wire:target="terapkanPeranOtomatis">Menerapkan...</span>
        </button>
    </div>

    <form wire:submit="buatRole" class="flex flex-wrap items-start gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
        <div class="min-w-60 flex-1">
            <label for="namaBaru" class="sr-only">Nama role baru</label>
            <input id="namaBaru" type="text" wire:model="namaBaru" maxlength="50" placeholder="Nama role baru, mis. Wali Kelas, BK, Operator"
                class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
            @error('namaBaru') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
        <button type="submit" wire:loading.attr="disabled" wire:target="buatRole"
            class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
            <span wire:loading.remove wire:target="buatRole">Buat role</span>
            <span wire:loading wire:target="buatRole">Membuat...</span>
        </button>
    </form>

    @if ($this->daftarRole->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-16 text-center shadow-sm ring-1 ring-slate-200/70">
            <p class="font-semibold text-slate-800">Belum ada role</p>
            <p class="mt-1 text-sm text-slate-500">Buat role pertama dengan form di atas.</p>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->daftarRole as $item)
                <button type="button" wire:key="role-{{ $item->id }}" wire:click="buka({{ $item->id }})" wire:loading.attr="disabled" wire:target="buka({{ $item->id }})"
                    class="group rounded-2xl bg-white p-5 text-left shadow-sm ring-1 ring-slate-200/70 transition hover:ring-utama-300 disabled:opacity-60">
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-utama-50 text-utama-600">
                            <x-sisfo.ikon nama="shield-check" class="size-5" />
                        </span>
                        @if ($this->roleSistem($item))
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Sistem</span>
                        @endif
                    </div>
                    <p class="mt-3 font-bold text-slate-900 group-hover:text-utama-700">{{ $this->labelRole($item) }}</p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $item->permissions_count }} izin · {{ $item->users_count }} pengguna
                        <span wire:loading wire:target="buka({{ $item->id }})" class="ml-1 text-utama-600">Memuat...</span>
                    </p>
                </button>
            @endforeach
        </div>
    @endif

    @if ($this->role)
        @php
            $roleDipilih = $this->role;
            $sistem = $this->roleSistem($roleDipilih);
        @endphp
        <div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="judul-role"
            x-data x-on:keydown.escape.window="$wire.tutup()">
            <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm" wire:click="tutup"></div>
            <div class="relative flex h-full w-full max-w-xl flex-col bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h2 id="judul-role" class="text-lg font-bold text-slate-900">{{ $this->labelRole($roleDipilih) }}</h2>
                        <p class="text-sm text-slate-500">{{ $sistem ? 'Role sistem: nama tetap, tidak bisa dihapus.' : 'Role buatan sekolah.' }}</p>
                    </div>
                    <button type="button" wire:click="tutup" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup panel">
                        <x-sisfo.ikon nama="x-mark" class="size-5" />
                    </button>
                </div>

                <div class="flex-1 space-y-7 overflow-y-auto px-6 py-5 text-sm">

                    @unless ($sistem)
                        <section>
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Nama role</h3>
                            <form wire:submit="gantiNama" class="mt-2 flex flex-wrap items-start gap-2">
                                <div class="min-w-52 flex-1">
                                    <label for="namaEdit" class="sr-only">Nama role</label>
                                    <input id="namaEdit" type="text" wire:model="namaEdit" maxlength="50"
                                        class="w-full rounded-lg border-0 bg-white px-3 py-2 ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                    @error('namaEdit') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <button type="submit" wire:loading.attr="disabled" wire:target="gantiNama"
                                    class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="gantiNama">Ganti nama</span>
                                    <span wire:loading wire:target="gantiNama">Menyimpan...</span>
                                </button>
                            </form>
                        </section>
                    @endunless

                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Izin</h3>
                        <form wire:submit="simpanIzin" class="mt-2 space-y-4">
                            @error('izinDipilih') <p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-700 ring-1 ring-rose-200">{{ $message }}</p> @enderror
                            @forelse ($this->kelompokIzin as $modul => $daftar)
                                <fieldset class="rounded-xl ring-1 ring-slate-200">
                                    <legend class="ml-3 px-1 text-xs font-bold text-slate-700">{{ $modul }}</legend>
                                    <div class="divide-y divide-slate-100">
                                        @foreach ($daftar as $izin)
                                            <label wire:key="izin-{{ $izin['nama'] }}" class="flex cursor-pointer items-start gap-3 px-4 py-3 hover:bg-slate-50">
                                                <input type="checkbox" wire:model="izinDipilih" value="{{ $izin['nama'] }}" class="mt-0.5 size-4 rounded border-slate-300 text-utama-600 focus:ring-utama-500">
                                                <span class="min-w-0">
                                                    <span class="font-semibold text-slate-900">{{ $izin['label'] }}</span>
                                                    @if ($izin['sensitif'])
                                                        <span class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">⚠️ Sensitif</span>
                                                    @endif
                                                    @if ($izin['keterangan'])
                                                        <span class="block text-xs text-slate-500">{{ $izin['keterangan'] }}</span>
                                                    @endif
                                                    <code class="block text-[11px] text-slate-400">{{ $izin['nama'] }}</code>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @empty
                                <p class="text-slate-500">Belum ada izin terdaftar.</p>
                            @endforelse
                            <button type="submit" wire:loading.attr="disabled" wire:target="simpanIzin"
                                class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                                <span wire:loading.remove wire:target="simpanIzin">Simpan izin</span>
                                <span wire:loading wire:target="simpanIzin">Menyimpan...</span>
                            </button>
                        </form>
                    </section>

                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Anggota ({{ $this->anggota->total() }})</h3>
                        <div class="relative mt-2">
                            <label for="cariAnggota" class="sr-only">Cari pengguna untuk ditambahkan</label>
                            <input id="cariAnggota" type="search" wire:model.live.debounce.400ms="cariAnggota" placeholder="Tambah anggota: ketik nama, username, atau email..."
                                class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                            @if (mb_strlen(trim($cariAnggota)) >= 2)
                                <ul class="mt-2 divide-y divide-slate-100 rounded-lg ring-1 ring-slate-200">
                                    @forelse ($this->calonAnggota as $calon)
                                        <li wire:key="calon-{{ $calon->id }}" class="flex items-center justify-between gap-3 px-3 py-2">
                                            <span class="min-w-0">
                                                <span class="block truncate font-medium text-slate-900">{{ $calon->name }}</span>
                                                <span class="block truncate text-xs text-slate-500">{{ $calon->username ?? $calon->email }}</span>
                                            </span>
                                            <button type="button" wire:click="tambahAnggota({{ $calon->id }})" wire:loading.attr="disabled" wire:target="tambahAnggota({{ $calon->id }})"
                                                class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
                                                <span wire:loading.remove wire:target="tambahAnggota({{ $calon->id }})">Tambahkan</span>
                                                <span wire:loading wire:target="tambahAnggota({{ $calon->id }})">Memproses...</span>
                                            </button>
                                        </li>
                                    @empty
                                        <li class="px-3 py-2 text-slate-500">Tidak ada pengguna yang cocok, atau sudah menjadi anggota.</li>
                                    @endforelse
                                </ul>
                            @endif
                        </div>

                        <ul class="mt-3 divide-y divide-slate-100">
                            @forelse ($this->anggota as $user)
                                <li wire:key="anggota-{{ $user->id }}" class="flex items-center justify-between gap-3 py-2">
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium text-slate-900">{{ $user->name }}@unless ($user->aktif) <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">Nonaktif</span>@endunless</span>
                                        <span class="block truncate text-xs text-slate-500">{{ $user->username ?? $user->email }}</span>
                                    </span>
                                    <button type="button"
                                        x-on:click="$dispatch('konfirmasi', {
                                            judul: 'Keluarkan dari role?',
                                            pesan: @js($user->name.' dikeluarkan dari role '.$this->labelRole($roleDipilih).' dan kehilangan izin dari role ini.'),
                                            tombol: 'Ya, keluarkan',
                                            bahaya: true,
                                            aksi: () => $wire.keluarkan({{ $user->id }}),
                                        })"
                                        wire:loading.attr="disabled" wire:target="keluarkan({{ $user->id }})"
                                        class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50 disabled:opacity-50">
                                        <span wire:loading.remove wire:target="keluarkan({{ $user->id }})">Keluarkan</span>
                                        <span wire:loading wire:target="keluarkan({{ $user->id }})">Memproses...</span>
                                    </button>
                                </li>
                            @empty
                                <li class="py-2 text-slate-500">Belum ada anggota.</li>
                            @endforelse
                        </ul>
                        @if ($this->anggota->hasPages())
                            <div class="mt-3">{{ $this->anggota->links(data: ['scrollTo' => false]) }}</div>
                        @endif
                    </section>

                    @unless ($sistem)
                        <section class="rounded-xl bg-rose-50/60 p-4 ring-1 ring-rose-200">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-rose-700">Hapus role</h3>
                            <p class="mt-1 text-rose-800">{{ $this->anggota->total() }} pengguna akan kehilangan izin dari role ini.</p>
                            <button type="button"
                                x-on:click="$dispatch('konfirmasi', {
                                    judul: 'Hapus role?',
                                    pesan: @js('Role '.$this->labelRole($roleDipilih).' dihapus. Semua anggotanya kehilangan izin dari role ini.'),
                                    tombol: 'Ya, hapus role',
                                    bahaya: true,
                                    rincian: @js([['Anggota', (string) $this->anggota->total()]]),
                                    aksi: () => $wire.hapusRole(),
                                })"
                                wire:loading.attr="disabled" wire:target="hapusRole"
                                class="mt-3 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-50">
                                <span wire:loading.remove wire:target="hapusRole">Hapus role</span>
                                <span wire:loading wire:target="hapusRole">Menghapus...</span>
                            </button>
                        </section>
                    @endunless
                </div>
            </div>
        </div>
    @endif
</div>
