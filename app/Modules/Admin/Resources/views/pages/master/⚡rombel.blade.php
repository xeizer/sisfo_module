<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Data Master rombel (hanya baca): pilih semester, jenis, dan tingkat; panel daftar anggota.
 */
new #[Layout('admin::layouts.app')] #[Title('Data Rombel')] class extends Component
{
    #[Url(except: '')]
    public string $semester = '';

    #[Url(except: 'kelas')]
    public string $jenis = 'kelas';

    #[Url(except: '')]
    public string $tingkat = '';

    /** rombongan_belajar_id yang sedang dibuka di panel detail. */
    public ?string $dipilih = null;

    public function mount(): void
    {
        $this->authorize(IzinAdmin::LihatMaster->value);

        if ($this->semester === '') {
            $this->semester = (string) Semester::query()->where('aktif', true)->value('semester_id');
        }
    }

    /**
     * @return Collection<int, Semester>
     */
    #[Computed]
    public function daftarSemester(): Collection
    {
        return Semester::query()->orderByDesc('semester_id')->get();
    }

    /**
     * @return Collection<int, Rombel>
     */
    #[Computed]
    public function rombel(): Collection
    {
        $this->authorize(IzinAdmin::LihatMaster->value);

        return Rombel::query()
            ->with(['jurusan:jurusan_id,nama,kelompok', 'wali:ptk_id,nama,gelar_depan,gelar_belakang'])
            ->withCount('anggotaRombel')
            ->where('semester_id', $this->semester)
            ->where('jenis_rombel', $this->jenis === 'ekskul' ? Rombel::JENIS_EKSKUL : Rombel::JENIS_KELAS)
            ->when($this->jenis === 'kelas' && in_array($this->tingkat, ['10', '11', '12'], true), fn (Builder $query) => $query->where('tingkat', (int) $this->tingkat))
            ->orderBy('tingkat')->orderBy('nama')
            ->get();
    }

    #[Computed]
    public function detail(): ?Rombel
    {
        if ($this->dipilih === null) {
            return null;
        }

        $this->authorize(IzinAdmin::LihatMaster->value);

        return Rombel::query()
            ->with([
                'jurusan:jurusan_id,nama,kelompok',
                'wali:ptk_id,nama,gelar_depan,gelar_belakang',
                'siswa' => fn ($query) => $query->select('master_siswa.peserta_didik_id', 'nama', 'nisn', 'jenis_kelamin', 'aktif')->orderBy('nama'),
            ])
            ->find($this->dipilih);
    }

    public function buka(string $rombelId): void
    {
        $this->dipilih = $rombelId;
        unset($this->detail);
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
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Data Rombel</h1>
            <p class="mt-1 text-sm text-slate-500">Rombongan belajar dari Dapodik per semester: kelas dan ekstrakurikuler.</p>
        </div>
        <span class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-slate-600 ring-1 ring-slate-200">{{ $this->rombel->count() }} rombel</span>
    </div>

    <div class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 sm:grid-cols-3">
        <div>
            <label class="sr-only" for="semester">Semester</label>
            <select id="semester" wire:model.live="semester" class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                @forelse ($this->daftarSemester as $item)
                    <option value="{{ $item->semester_id }}">{{ $item->tahun_ajaran }} {{ $item->semester == 1 ? 'Ganjil' : 'Genap' }}{{ $item->aktif ? ' (aktif)' : '' }}</option>
                @empty
                    <option value="">Belum ada semester</option>
                @endforelse
            </select>
        </div>
        <div>
            <label class="sr-only" for="jenis">Jenis</label>
            <select id="jenis" wire:model.live="jenis" class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                <option value="kelas">Kelas</option>
                <option value="ekskul">Ekstrakurikuler</option>
            </select>
        </div>
        <div>
            <label class="sr-only" for="tingkat">Tingkat</label>
            <select id="tingkat" wire:model.live="tingkat" @disabled($jenis !== 'kelas') class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none disabled:opacity-50">
                <option value="">Semua tingkat</option>
                <option value="10">Kelas X</option>
                <option value="11">Kelas XI</option>
                <option value="12">Kelas XII</option>
            </select>
        </div>
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div wire:loading.flex wire:target="semester,jenis,tingkat"
            class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if ($this->rombel->isEmpty())
            <div class="px-6 py-16 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-sisfo.ikon nama="folder" class="size-6" />
                </span>
                <p class="mt-3 font-semibold text-slate-800">Tidak ada rombel</p>
                <p class="mt-1 text-sm text-slate-500">Belum ada rombel untuk pilihan ini. Jalankan Sinkron Dapodik untuk semester tersebut.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            @if ($jenis === 'kelas')
                                <th scope="col" class="px-4 py-3">Jurusan</th>
                            @endif
                            <th scope="col" class="px-4 py-3">{{ $jenis === 'kelas' ? 'Wali kelas' : 'Pembina' }}</th>
                            <th scope="col" class="px-4 py-3 text-right">Anggota</th>
                            <th scope="col" class="px-4 py-3 text-right"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->rombel as $item)
                            <tr wire:key="rombel-{{ $item->rombongan_belajar_id }}" @class(['hover:bg-slate-50/60', 'opacity-60' => ! $item->aktif])>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ $item->nama }}</p>
                                    @unless ($item->aktif)
                                        <p class="text-xs text-slate-500">Tidak ada lagi di Dapodik</p>
                                    @endunless
                                </td>
                                @if ($jenis === 'kelas')
                                    <td class="px-4 py-3 text-slate-600">{{ $item->jurusan?->nama ?? '—' }}@if ($item->jurusan?->kelompok)<span class="block text-xs text-slate-400">{{ $item->jurusan->kelompok }}</span>@endif</td>
                                @endif
                                <td class="px-4 py-3 text-slate-600">{{ $item->wali?->nama_lengkap ?? '—' }}</td>
                                <td class="px-4 py-3 text-right font-semibold text-slate-900">{{ $item->anggota_rombel_count }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button" wire:click="buka('{{ $item->rombongan_belajar_id }}')" wire:loading.attr="disabled" wire:target="buka('{{ $item->rombongan_belajar_id }}')"
                                        class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
                                        <span wire:loading.remove wire:target="buka('{{ $item->rombongan_belajar_id }}')">Anggota</span>
                                        <span wire:loading wire:target="buka('{{ $item->rombongan_belajar_id }}')">Memuat...</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($this->detail)
        @php $rombelDipilih = $this->detail; @endphp
        <div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="judul-detail"
            x-data x-on:keydown.escape.window="$wire.tutup()">
            <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm" wire:click="tutup"></div>
            <div class="relative flex h-full w-full max-w-lg flex-col bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h2 id="judul-detail" class="text-lg font-bold text-slate-900">{{ $rombelDipilih->nama }}</h2>
                        <p class="text-sm text-slate-500">
                            {{ $rombelDipilih->jenis_rombel === \App\Modules\Master\Models\Rombel::JENIS_EKSKUL ? 'Pembina' : 'Wali kelas' }}: {{ $rombelDipilih->wali?->nama_lengkap ?? '—' }}
                            · {{ $rombelDipilih->siswa->count() }} anggota
                        </p>
                    </div>
                    <button type="button" wire:click="tutup" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup detail">
                        <x-sisfo.ikon nama="x-mark" class="size-5" />
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto px-6 py-5 text-sm">
                    <ol class="divide-y divide-slate-100">
                        @forelse ($rombelDipilih->siswa as $siswa)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0">
                                    <span class="mr-2 text-slate-400">{{ $loop->iteration }}.</span>
                                    <span class="font-medium text-slate-900">{{ $siswa->nama }}</span>
                                    @unless ($siswa->aktif)
                                        <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">Nonaktif</span>
                                    @endunless
                                </span>
                                <span class="shrink-0 text-slate-500">{{ $siswa->nisn ?? '—' }} · {{ $siswa->jenis_kelamin ?? '—' }}</span>
                            </li>
                        @empty
                            <li class="py-2 text-slate-500">Belum ada anggota.</li>
                        @endforelse
                    </ol>
                </div>
            </div>
        </div>
    @endif
</div>
