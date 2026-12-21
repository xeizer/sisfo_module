<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as KoleksiDasar;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Data Master jurusan: nama dari Dapodik, kelompok diisi lokal (tidak ditimpa sinkron)
 * untuk menyatukan nama jurusan lama dan baru.
 */
new #[Layout('admin::layouts.app')] #[Title('Data Jurusan')] class extends Component
{
    /** jurusan_id yang sedang diedit. */
    public ?string $diedit = null;

    public string $kelompok = '';

    public ?string $pesan = null;

    public function mount(): void
    {
        $this->authorize(IzinAdmin::LihatMaster->value);
    }

    /**
     * @return Collection<int, Jurusan>
     */
    #[Computed]
    public function jurusan(): Collection
    {
        $this->authorize(IzinAdmin::LihatMaster->value);

        $semesterAktif = Semester::query()->where('aktif', true)->value('semester_id');

        return Jurusan::query()
            ->withCount(['rombel' => fn ($query) => $query
                ->where('semester_id', $semesterAktif)
                ->where('jenis_rombel', Rombel::JENIS_KELAS)])
            // NULL (belum diisi) tampil paling atas di SQLite maupun MariaDB.
            ->orderBy('kelompok')
            ->orderBy('nama')
            ->get();
    }

    /**
     * Kelompok yang sudah dipakai, untuk saran isian supaya penulisannya seragam.
     *
     * @return KoleksiDasar<int, string>
     */
    #[Computed]
    public function daftarKelompok(): KoleksiDasar
    {
        return Jurusan::query()->whereNotNull('kelompok')->distinct()->orderBy('kelompok')->pluck('kelompok');
    }

    public function edit(string $jurusanId): void
    {
        $this->authorize(IzinAdmin::KelolaMaster->value);

        $jurusan = Jurusan::query()->findOrFail($jurusanId);

        $this->diedit = $jurusan->jurusan_id;
        $this->kelompok = (string) $jurusan->kelompok;
        $this->pesan = null;
        $this->resetValidation();
    }

    public function batal(): void
    {
        $this->diedit = null;
        $this->resetValidation();
    }

    public function simpan(): void
    {
        $this->authorize(IzinAdmin::KelolaMaster->value);

        $jurusan = Jurusan::query()->findOrFail($this->diedit);

        $data = $this->validate(
            ['kelompok' => ['nullable', 'string', 'max:100']],
            [],
            ['kelompok' => 'kelompok'],
        );

        $kelompok = trim($data['kelompok'] ?? '');
        $jurusan->update(['kelompok' => $kelompok !== '' ? $kelompok : null]);

        $this->diedit = null;
        unset($this->jurusan, $this->daftarKelompok);
        $this->pesan = $kelompok !== ''
            ? "Kelompok {$jurusan->nama} disimpan: {$kelompok}."
            : "Kelompok {$jurusan->nama} dikosongkan.";
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Data Jurusan</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">Nama jurusan dari Dapodik bisa berbeda antar angkatan. Isi <strong>kelompok</strong> yang sama untuk jurusan yang sebenarnya satu, misalnya "TKJ". Kelompok tidak ditimpa sinkron.</p>
        </div>
        <span class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-slate-600 ring-1 ring-slate-200">{{ $this->jurusan->count() }} jurusan</span>
    </div>

    @if ($pesan)
        <div class="flex items-start justify-between gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status" wire:key="pesan-{{ md5($pesan) }}">
            <span>{{ $pesan }}</span>
            <button type="button" wire:click="$set('pesan', null)" class="text-emerald-700 hover:text-emerald-900" aria-label="Tutup pesan">
                <x-sisfo.ikon nama="x-mark" class="size-4" />
            </button>
        </div>
    @endif

    <datalist id="saran-kelompok">
        @foreach ($this->daftarKelompok as $item)
            <option value="{{ $item }}"></option>
        @endforeach
    </datalist>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        @if ($this->jurusan->isEmpty())
            <div class="px-6 py-16 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-sisfo.ikon nama="folder" class="size-6" />
                </span>
                <p class="mt-3 font-semibold text-slate-800">Belum ada data jurusan</p>
                <p class="mt-1 text-sm text-slate-500">Jurusan diambil dari rombel kelas saat Sinkron Dapodik.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nama di Dapodik</th>
                            <th scope="col" class="px-4 py-3">Kelompok</th>
                            <th scope="col" class="px-4 py-3 text-right">Rombel semester aktif</th>
                            <th scope="col" class="px-4 py-3 text-right"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->jurusan as $item)
                            <tr wire:key="jurusan-{{ $item->jurusan_id }}" class="hover:bg-slate-50/60">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ $item->nama }}</td>
                                <td class="px-4 py-3">
                                    @if ($diedit === $item->jurusan_id)
                                        <form wire:submit="simpan" class="flex flex-wrap items-start gap-2">
                                            <div>
                                                <label for="kelompok" class="sr-only">Kelompok {{ $item->nama }}</label>
                                                <input id="kelompok" type="text" wire:model="kelompok" list="saran-kelompok" maxlength="100" autofocus placeholder="mis. TKJ"
                                                    class="w-48 rounded-lg border-0 bg-white px-3 py-1.5 ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                                @error('kelompok') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                            </div>
                                            <button type="submit" wire:loading.attr="disabled" wire:target="simpan"
                                                class="rounded-lg bg-utama-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                                                <span wire:loading.remove wire:target="simpan">Simpan</span>
                                                <span wire:loading wire:target="simpan">Menyimpan...</span>
                                            </button>
                                            <button type="button" wire:click="batal" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
                                        </form>
                                    @elseif ($item->kelompok)
                                        <span class="rounded-full bg-utama-50 px-2.5 py-0.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200">{{ $item->kelompok }}</span>
                                    @else
                                        <span class="text-slate-400">Belum diisi</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ $item->rombel_count }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @can(\App\Modules\Admin\Enums\IzinAdmin::KelolaMaster->value)
                                        @if ($diedit !== $item->jurusan_id)
                                            <button type="button" wire:click="edit('{{ $item->jurusan_id }}')" wire:loading.attr="disabled" wire:target="edit('{{ $item->jurusan_id }}')"
                                                class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">Ubah kelompok</button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
