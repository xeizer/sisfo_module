<?php

use App\Models\User;
use App\Modules\Admin\Exceptions\AkunTidakBisaDibuat;
use App\Modules\Admin\Services\PembuatAkun;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pembuatan akun siswa per rombel kelas di semester aktif: per siswa atau satu rombel.
 */
new #[Layout('admin::layouts.app')] #[Title('Akun Siswa')] class extends Component
{
    #[Url(except: '')]
    public string $rombel = '';

    /** @var array<string, string> email opsional per peserta_didik_id */
    public array $emailSiswa = [];

    /** @var list<array{nama: string, username: string, password: string, peringatan: ?string}> */
    public array $hasil = [];


    public function mount(): void
    {
        $this->authorize('create', User::class);
    }

    public function updatedRombel(): void
    {
        $this->reset('emailSiswa');
    }

    /**
     * Rombel kelas aktif di semester aktif.
     *
     * @return Collection<int, Rombel>
     */
    #[Computed]
    public function daftarRombel(): Collection
    {
        $semesterId = Semester::query()->where('aktif', true)->value('semester_id');

        return Rombel::query()
            ->yangAktif()
            ->where('jenis_rombel', Rombel::JENIS_KELAS)
            ->where('semester_id', $semesterId)
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get();
    }

    #[Computed]
    public function rombelTerpilih(): ?Rombel
    {
        return $this->daftarRombel->firstWhere('rombongan_belajar_id', $this->rombel);
    }

    /**
     * @return Collection<int, Siswa>
     */
    #[Computed]
    public function daftarSiswa(): Collection
    {
        return $this->rombelTerpilih?->siswa()
            ->where('master_siswa.aktif', true)
            ->orderBy('master_siswa.nama')
            ->get() ?? new Collection;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function akunAda(): array
    {
        return User::query()
            ->whereIn('peserta_didik_id', $this->daftarSiswa->pluck('peserta_didik_id'))
            ->pluck('username', 'peserta_didik_id')
            ->all();
    }

    public function buatAkun(string $pesertaDidikId, PembuatAkun $pembuatAkun): void
    {
        $this->authorize('create', User::class);

        $this->validate(
            ["emailSiswa.{$pesertaDidikId}" => ['nullable', 'email', 'max:255']],
            attributes: ["emailSiswa.{$pesertaDidikId}" => 'email'],
        );

        $siswa = Siswa::query()->yangAktif()->findOrFail($pesertaDidikId);

        $this->jalankan(fn (): array => [$pembuatAkun->buatUntukSiswa($siswa, $this->emailSiswa[$pesertaDidikId] ?? null)]);
    }

    public function buatSatuRombel(PembuatAkun $pembuatAkun): void
    {
        $this->authorize('create', User::class);

        $rombel = $this->rombelTerpilih ?? abort(404);

        $berhasil = $this->jalankan(fn (): array => $pembuatAkun->buatUntukRombel($rombel));

        if ($berhasil && $this->hasil === []) {
            $this->dispatch('toast', pesan: "Semua siswa aktif di {$rombel->nama} sudah punya akun.", jenis: 'peringatan');
        }
    }

    public function tutupHasil(): void
    {
        $this->hasil = [];
    }

    /**
     * Jalankan pembuatan akun; kegagalan dikirim sebagai toast.
     *
     * @param  Closure(): list<array{nama: string, username: string, password: string, peringatan: ?string}>  $aksi
     */
    private function jalankan(Closure $aksi): bool
    {
        try {
            $this->hasil = $aksi();

            return true;
        } catch (AkunTidakBisaDibuat $e) {
            $this->dispatch('toast', pesan: $e->getMessage(), jenis: 'gagal');
        } catch (UniqueConstraintViolationException) {
            $this->dispatch('toast', pesan: 'Akun baru saja dibuat oleh admin lain. Muat ulang halaman lalu periksa kembali.', jenis: 'gagal');
        }

        return false;
    }
};
?>

<div class="space-y-5">
    <div class="print:hidden">
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Akun Siswa</h1>
        <p class="mt-1 text-sm text-slate-500">Username memakai NISN. Pilih rombel kelas di semester aktif.</p>
    </div>

    @if ($hasil !== [])
        @include('admin::partials.daftar-password', ['hasil' => $hasil])
    @endif


    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 print:hidden">
        <label for="rombel" class="text-sm font-medium text-slate-700">Rombel</label>
        <select id="rombel" wire:model.live="rombel"
            class="min-w-60 flex-1 rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none sm:flex-none">
            <option value="">Pilih rombel kelas...</option>
            @foreach ($this->daftarRombel as $pilihan)
                <option value="{{ $pilihan->rombongan_belajar_id }}">{{ $pilihan->nama }}</option>
            @endforeach
        </select>

        @if ($this->rombelTerpilih)
            @php $jumlahBelum = $this->daftarSiswa->count() - count($this->akunAda); @endphp
            <button type="button"
                x-on:click="$dispatch('konfirmasi', {
                    judul: 'Buat akun siswa?',
                    pesan: 'Akun dibuat untuk siswa yang belum punya akun. Password awal tampil sekali setelah selesai; cetak atau catat sebelum menutupnya.',
                    tombol: 'Ya, buat akun',
                    rincian: @js([['Rombel', $this->rombelTerpilih->nama], ['Siswa', (string) $jumlahBelum]]),
                    aksi: () => $wire.buatSatuRombel(),
                })"
                wire:loading.attr="disabled" wire:target="buatSatuRombel" @disabled($jumlahBelum === 0)
                class="ml-auto rounded-xl bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="buatSatuRombel">Buat akun satu rombel ({{ $jumlahBelum }})</span>
                <span wire:loading wire:target="buatSatuRombel">Membuat akun...</span>
            </button>
        @endif
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70 print:hidden">
        <div wire:loading.flex wire:target="rombel" class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if (! $this->rombelTerpilih)
            <div class="px-6 py-16 text-center">
                <p class="font-semibold text-slate-800">{{ $this->daftarRombel->isEmpty() ? 'Belum ada rombel kelas di semester aktif' : 'Pilih rombel terlebih dahulu' }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $this->daftarRombel->isEmpty() ? 'Jalankan sinkron Dapodik terlebih dahulu.' : 'Daftar siswa akan tampil di sini.' }}</p>
            </div>
        @elseif ($this->daftarSiswa->isEmpty())
            <div class="px-6 py-16 text-center">
                <p class="font-semibold text-slate-800">Tidak ada siswa aktif di rombel ini</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">NISN / username</th>
                            <th scope="col" class="px-4 py-3">Email (opsional)</th>
                            <th scope="col" class="px-4 py-3 text-right">Akun</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->daftarSiswa as $siswa)
                            @php $punyaAkun = isset($this->akunAda[$siswa->peserta_didik_id]); @endphp
                            <tr wire:key="siswa-{{ $siswa->peserta_didik_id }}" class="hover:bg-slate-50/60">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ $siswa->nama }}</td>
                                <td class="px-4 py-3 font-mono text-slate-700">{{ $punyaAkun ? $this->akunAda[$siswa->peserta_didik_id] : ($siswa->nisn ?? '—') }}</td>
                                <td class="px-4 py-3">
                                    @if ($punyaAkun)
                                        <span class="text-slate-400">—</span>
                                    @else
                                        <label class="sr-only" for="email-{{ $siswa->peserta_didik_id }}">Email untuk {{ $siswa->nama }}</label>
                                        <input id="email-{{ $siswa->peserta_didik_id }}" type="email" wire:model="emailSiswa.{{ $siswa->peserta_didik_id }}"
                                            placeholder="{{ $siswa->email ?: 'boleh kosong' }}"
                                            class="w-full min-w-48 rounded-lg border-0 bg-slate-50 px-2 py-1.5 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                        @error('emailSiswa.'.$siswa->peserta_didik_id)
                                            <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p>
                                        @enderror
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($punyaAkun)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">Sudah punya</span>
                                    @else
                                        <button type="button" wire:click="buatAkun('{{ $siswa->peserta_didik_id }}')"
                                            wire:loading.attr="disabled" wire:target="buatAkun('{{ $siswa->peserta_didik_id }}')"
                                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
                                            <span wire:loading.remove wire:target="buatAkun('{{ $siswa->peserta_didik_id }}')">Buat akun</span>
                                            <span wire:loading wire:target="buatAkun('{{ $siswa->peserta_didik_id }}')">Membuat...</span>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
