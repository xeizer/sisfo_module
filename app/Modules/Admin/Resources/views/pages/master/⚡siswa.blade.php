<?php

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Data Master siswa (hanya baca): cari, filter rombel/tingkat/status, dan panel detail.
 * Data pribadi tampil untuk semua yang boleh membuka Data Master (keputusan sekolah).
 */
new #[Layout('admin::layouts.app')] #[Title('Data Siswa')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $rombel = '';

    #[Url(except: '')]
    public string $tingkat = '';

    #[Url(except: 'aktif')]
    public string $status = 'aktif';

    /** peserta_didik_id yang sedang dibuka di panel detail. */
    public ?string $dipilih = null;

    public function mount(): void
    {
        $this->authorize(IzinAdmin::LihatMaster->value);
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'rombel', 'tingkat', 'status'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function semesterAktif(): ?Semester
    {
        return Semester::query()->where('aktif', true)->first();
    }

    /**
     * Rombel kelas semester aktif untuk filter.
     *
     * @return Collection<int, Rombel>
     */
    #[Computed]
    public function daftarRombel(): Collection
    {
        return Rombel::query()
            ->where('semester_id', $this->semesterAktif?->semester_id)
            ->where('jenis_rombel', Rombel::JENIS_KELAS)
            ->orderBy('tingkat')->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat']);
    }

    /**
     * @return LengthAwarePaginator<int, Siswa>
     */
    #[Computed]
    public function siswa(): LengthAwarePaginator
    {
        $this->authorize(IzinAdmin::LihatMaster->value);

        $cari = trim($this->cari);
        $semesterId = $this->semesterAktif?->semester_id;
        $kelasSemesterAktif = fn ($query) => $query->where('semester_id', $semesterId)->where('jenis_rombel', Rombel::JENIS_KELAS);

        return Siswa::query()
            ->with(['rombel' => $kelasSemesterAktif])
            ->when($cari !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('nama', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('nisn', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('nipd', "%{$cari}%", caseSensitive: false)))
            ->when($this->rombel !== '', fn (Builder $query) => $query->whereHas('rombel', fn ($query) => $query->whereKey($this->rombel)))
            ->when(in_array($this->tingkat, ['10', '11', '12'], true), fn (Builder $query) => $query->whereHas('rombel', fn ($query) => $kelasSemesterAktif($query)->where('tingkat', (int) $this->tingkat)))
            ->when($this->status === 'aktif', fn (Builder $query) => $query->where('aktif', true))
            ->when($this->status === 'nonaktif', fn (Builder $query) => $query->where('aktif', false))
            ->orderBy('nama')
            ->paginate(25);
    }

    /**
     * peserta_didik_id di halaman ini yang sudah punya akun (satu query).
     *
     * @return array<string, true>
     */
    #[Computed]
    public function punyaAkun(): array
    {
        return User::query()
            ->whereIn('peserta_didik_id', $this->siswa->pluck('peserta_didik_id'))
            ->pluck('peserta_didik_id')
            ->flip()->map(fn (): bool => true)->all();
    }

    #[Computed]
    public function detail(): ?Siswa
    {
        if ($this->dipilih === null) {
            return null;
        }

        $this->authorize(IzinAdmin::LihatMaster->value);

        return Siswa::query()
            ->with(['rombel' => fn ($query) => $query->with('semester')->orderByDesc('semester_id')])
            ->find($this->dipilih);
    }

    #[Computed]
    public function akunDetail(): ?User
    {
        return $this->detail
            ? User::query()->where('peserta_didik_id', $this->detail->peserta_didik_id)->first(['id', 'username', 'aktif'])
            : null;
    }

    public function buka(string $pesertaDidikId): void
    {
        $this->dipilih = $pesertaDidikId;
        unset($this->detail, $this->akunDetail);
    }

    public function tutup(): void
    {
        $this->dipilih = null;
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Data Siswa</h1>
            <p class="mt-1 text-sm text-slate-500">Data dari Dapodik, diperbarui lewat Sinkron Dapodik. Rombel dan tingkat mengikuti semester aktif{{ $this->semesterAktif ? ' ('.$this->semesterAktif->tahun_ajaran.' '.($this->semesterAktif->semester == 1 ? 'Ganjil' : 'Genap').')' : '' }}.</p>
        </div>
        <span class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-slate-600 ring-1 ring-slate-200">{{ number_format($this->siswa->total(), 0, ',', '.') }} siswa</span>
    </div>

    <div class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 md:grid-cols-[1fr_auto_auto_auto]">
        <label class="sr-only" for="cari">Cari siswa</label>
        <input id="cari" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama, NISN, atau NIPD..."
            class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">

        <label class="sr-only" for="rombel">Rombel</label>
        <select id="rombel" wire:model.live="rombel" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua rombel</option>
            @foreach ($this->daftarRombel as $item)
                <option value="{{ $item->rombongan_belajar_id }}">{{ $item->nama }}</option>
            @endforeach
        </select>

        <label class="sr-only" for="tingkat">Tingkat</label>
        <select id="tingkat" wire:model.live="tingkat" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua tingkat</option>
            <option value="10">Kelas X</option>
            <option value="11">Kelas XI</option>
            <option value="12">Kelas XII</option>
        </select>

        <label class="sr-only" for="status">Status</label>
        <select id="status" wire:model.live="status" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
            <option value="semua">Semua status</option>
        </select>
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div wire:loading.flex wire:target="cari,rombel,tingkat,status,gotoPage,nextPage,previousPage"
            class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if ($this->siswa->isEmpty())
            <div class="px-6 py-16 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-sisfo.ikon nama="academic-cap" class="size-6" />
                </span>
                @if ($cari !== '' || $rombel !== '' || $tingkat !== '' || $status !== 'aktif')
                    <p class="mt-3 font-semibold text-slate-800">Tidak ada siswa yang cocok</p>
                    <p class="mt-1 text-sm text-slate-500">Coba ubah kata kunci atau filter.</p>
                @else
                    <p class="mt-3 font-semibold text-slate-800">Belum ada data siswa</p>
                    <p class="mt-1 text-sm text-slate-500">Jalankan Sinkron Dapodik untuk mengisi data.</p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">NISN / NIPD</th>
                            <th scope="col" class="px-4 py-3">Rombel</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Akun</th>
                            <th scope="col" class="px-4 py-3 text-right"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->siswa as $item)
                            <tr wire:key="siswa-{{ $item->peserta_didik_id }}" class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ $item->nama }}</p>
                                    <p class="text-xs text-slate-500">{{ $item->jenis_kelamin === 'L' ? 'Laki-laki' : ($item->jenis_kelamin === 'P' ? 'Perempuan' : '—') }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $item->nisn ?? '—' }}<span class="text-slate-400"> / {{ $item->nipd ?? '—' }}</span></td>
                                <td class="px-4 py-3 text-slate-600">{{ $item->rombel->first()?->nama ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    @if ($item->aktif)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">Aktif</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ isset($this->punyaAkun[$item->peserta_didik_id]) ? 'Sudah' : 'Belum' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button" wire:click="buka('{{ $item->peserta_didik_id }}')" wire:loading.attr="disabled" wire:target="buka('{{ $item->peserta_didik_id }}')"
                                        class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
                                        <span wire:loading.remove wire:target="buka('{{ $item->peserta_didik_id }}')">Detail</span>
                                        <span wire:loading wire:target="buka('{{ $item->peserta_didik_id }}')">Memuat...</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->siswa->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $this->siswa->links() }}</div>
            @endif
        @endif
    </div>

    @if ($this->detail)
        @php $siswa = $this->detail; @endphp
        <div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="judul-detail"
            x-data x-on:keydown.escape.window="$wire.tutup()">
            <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm" wire:click="tutup"></div>
            <div class="relative flex h-full w-full max-w-lg flex-col bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h2 id="judul-detail" class="text-lg font-bold text-slate-900">{{ $siswa->nama }}</h2>
                        <p class="text-sm text-slate-500">NISN {{ $siswa->nisn ?? '—' }} · {{ $siswa->aktif ? 'Aktif' : 'Nonaktif' }}</p>
                    </div>
                    <button type="button" wire:click="tutup" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup detail">
                        <x-sisfo.ikon nama="x-mark" class="size-5" />
                    </button>
                </div>
                <div class="flex-1 space-y-6 overflow-y-auto px-6 py-5 text-sm">
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Identitas</h3>
                        <dl class="mt-2 divide-y divide-slate-100">
                            @include('admin::partials.master.baris-detail', ['label' => 'NIPD', 'nilai' => $siswa->nipd])
                            @include('admin::partials.master.baris-detail', ['label' => 'NIK', 'nilai' => $siswa->nik])
                            @include('admin::partials.master.baris-detail', ['label' => 'Jenis kelamin', 'nilai' => $siswa->jenis_kelamin === 'L' ? 'Laki-laki' : ($siswa->jenis_kelamin === 'P' ? 'Perempuan' : null)])
                            @include('admin::partials.master.baris-detail', ['label' => 'Tempat, tgl lahir', 'nilai' => collect([$siswa->tempat_lahir, $siswa->tanggal_lahir?->translatedFormat('d F Y')])->filter()->implode(', ')])
                            @include('admin::partials.master.baris-detail', ['label' => 'Agama', 'nilai' => $siswa->agama])
                            @include('admin::partials.master.baris-detail', ['label' => 'Kebutuhan khusus', 'nilai' => $siswa->kebutuhan_khusus])
                        </dl>
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Sekolah</h3>
                        <dl class="mt-2 divide-y divide-slate-100">
                            @include('admin::partials.master.baris-detail', ['label' => 'Tanggal masuk', 'nilai' => $siswa->tanggal_masuk_sekolah?->translatedFormat('d F Y')])
                            @include('admin::partials.master.baris-detail', ['label' => 'Jenis pendaftaran', 'nilai' => $siswa->jenis_pendaftaran])
                            @include('admin::partials.master.baris-detail', ['label' => 'Sekolah asal', 'nilai' => $siswa->sekolah_asal])
                            @include('admin::partials.master.baris-detail', ['label' => 'Akun Sisfo', 'nilai' => $this->akunDetail ? $this->akunDetail->username.($this->akunDetail->aktif ? '' : ' (nonaktif)') : 'Belum punya akun'])
                        </dl>
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Rombel</h3>
                        <ul class="mt-2 space-y-1.5">
                            @forelse ($siswa->rombel as $item)
                                <li class="flex justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2">
                                    <span class="font-medium text-slate-900">{{ $item->nama }}</span>
                                    <span class="text-slate-500">{{ $item->jenis_rombel === \App\Modules\Master\Models\Rombel::JENIS_EKSKUL ? 'Ekskul' : 'Kelas' }} · {{ $item->semester_id }}</span>
                                </li>
                            @empty
                                <li class="text-slate-500">Tidak tercatat di rombel mana pun.</li>
                            @endforelse
                        </ul>
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kontak & keluarga</h3>
                        <dl class="mt-2 divide-y divide-slate-100">
                            @include('admin::partials.master.baris-detail', ['label' => 'Alamat', 'nilai' => $siswa->alamat_jalan])
                            @include('admin::partials.master.baris-detail', ['label' => 'HP', 'nilai' => $siswa->nomor_telepon_seluler])
                            @include('admin::partials.master.baris-detail', ['label' => 'Telepon rumah', 'nilai' => $siswa->nomor_telepon_rumah])
                            @include('admin::partials.master.baris-detail', ['label' => 'Email', 'nilai' => $siswa->email])
                            @include('admin::partials.master.baris-detail', ['label' => 'Ayah', 'nilai' => collect([$siswa->nama_ayah, $siswa->pekerjaan_ayah])->filter()->implode(' · ')])
                            @include('admin::partials.master.baris-detail', ['label' => 'Ibu', 'nilai' => collect([$siswa->nama_ibu, $siswa->pekerjaan_ibu])->filter()->implode(' · ')])
                            @include('admin::partials.master.baris-detail', ['label' => 'Wali', 'nilai' => collect([$siswa->nama_wali, $siswa->pekerjaan_wali])->filter()->implode(' · ')])
                        </dl>
                    </section>
                </div>
            </div>
        </div>
    @endif
</div>
