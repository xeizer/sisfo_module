<?php

use App\Models\User;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Models\Gtk;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Data Master GTK: cari, filter, panel detail, serta edit gelar dan kode guru (kolom lokal, tidak ditimpa sinkron).
 * Data pribadi tampil untuk semua yang boleh membuka Data Master (keputusan sekolah).
 */
new #[Layout('admin::layouts.app')] #[Title('Data GTK')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $jenis = '';

    #[Url(except: 'aktif')]
    public string $status = 'aktif';

    /** ptk_id yang sedang dibuka di panel detail. */
    public ?string $dipilih = null;

    public string $gelarDepan = '';

    public string $gelarBelakang = '';

    public string $kodeGuru = '';


    public function mount(): void
    {
        $this->authorize(IzinAdmin::LihatMaster->value);
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'jenis', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function daftarJenis(): Collection
    {
        return Gtk::query()->whereNotNull('jenis_ptk')->distinct()->orderBy('jenis_ptk')->pluck('jenis_ptk');
    }

    /**
     * @return LengthAwarePaginator<int, Gtk>
     */
    #[Computed]
    public function gtk(): LengthAwarePaginator
    {
        $this->authorize(IzinAdmin::LihatMaster->value);

        $cari = trim($this->cari);

        return Gtk::query()
            ->when($cari !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('nama', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('nip', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('kode_guru', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('nuptk', "%{$cari}%", caseSensitive: false)))
            ->when($this->jenis !== '', fn (Builder $query) => $query->where('jenis_ptk', $this->jenis))
            ->when($this->status === 'aktif', fn (Builder $query) => $query->where('aktif', true))
            ->when($this->status === 'nonaktif', fn (Builder $query) => $query->where('aktif', false))
            ->orderBy('nama')
            ->paginate(25);
    }

    /**
     * ptk_id di halaman ini yang sudah punya akun (satu query).
     *
     * @return array<string, true>
     */
    #[Computed]
    public function punyaAkun(): array
    {
        return User::query()
            ->whereIn('ptk_id', $this->gtk->pluck('ptk_id'))
            ->pluck('ptk_id')
            ->flip()->map(fn (): bool => true)->all();
    }

    #[Computed]
    public function detail(): ?Gtk
    {
        if ($this->dipilih === null) {
            return null;
        }

        $this->authorize(IzinAdmin::LihatMaster->value);

        return Gtk::query()
            ->with(['rombel' => fn ($query) => $query->orderByDesc('semester_id')->orderBy('nama')])
            ->find($this->dipilih);
    }

    #[Computed]
    public function akunDetail(): ?User
    {
        return $this->detail
            ? User::query()->where('ptk_id', $this->detail->ptk_id)->first(['id', 'username', 'aktif'])
            : null;
    }

    /**
     * Pratinjau nama lengkap dengan gelar yang sedang diketik.
     */
    #[Computed]
    public function pratinjauNama(): ?string
    {
        if (! $this->detail) {
            return null;
        }

        return (new Gtk([
            'nama' => $this->detail->nama,
            'gelar_depan' => $this->gelarDepan,
            'gelar_belakang' => $this->gelarBelakang,
        ]))->nama_lengkap;
    }

    public function buka(string $ptkId): void
    {
        $this->dipilih = $ptkId;
        $this->resetValidation();
        unset($this->detail, $this->akunDetail);

        $this->gelarDepan = (string) $this->detail?->gelar_depan;
        $this->gelarBelakang = (string) $this->detail?->gelar_belakang;
        $this->kodeGuru = (string) $this->detail?->kode_guru;
    }

    public function tutup(): void
    {
        $this->dipilih = null;
    }

    public function simpanGelar(): void
    {
        $this->authorize(IzinAdmin::KelolaMaster->value);

        $gtk = Gtk::query()->findOrFail($this->dipilih);

        $data = $this->validate([
            'gelarDepan' => ['nullable', 'string', 'max:50', 'regex:/^[\pL\pN .,\-()]*$/u'],
            'gelarBelakang' => ['nullable', 'string', 'max:50', 'regex:/^[\pL\pN .,\-()]*$/u'],
        ], [
            'gelarDepan.regex' => 'Gelar depan hanya boleh berisi huruf, angka, titik, koma, tanda hubung, dan kurung.',
            'gelarBelakang.regex' => 'Gelar belakang hanya boleh berisi huruf, angka, titik, koma, tanda hubung, dan kurung.',
        ], [
            'gelarDepan' => 'gelar depan',
            'gelarBelakang' => 'gelar belakang',
        ]);

        $gtk->update([
            'gelar_depan' => trim($data['gelarDepan'] ?? '') ?: null,
            'gelar_belakang' => trim($data['gelarBelakang'] ?? '') ?: null,
        ]);

        unset($this->detail, $this->gtk);
        $this->dispatch('toast', pesan: "Gelar disimpan. Nama lengkap: {$gtk->nama_lengkap}");
    }

    /**
     * Simpan kode guru (format bebas, maks. 20 karakter). Kosong = hapus kode.
     * Harus unik di antara GTK aktif lain, tanpa membedakan huruf besar/kecil.
     */
    public function simpanKodeGuru(): void
    {
        $this->authorize(IzinAdmin::KelolaMaster->value);

        $gtk = Gtk::query()->findOrFail($this->dipilih);
        $this->kodeGuru = trim($this->kodeGuru);

        $this->validate([
            'kodeGuru' => ['nullable', 'string', 'max:20', function (string $atribut, ?string $nilai, Closure $gagal) use ($gtk): void {
                if (blank($nilai)) {
                    return;
                }

                $pemilik = Gtk::query()
                    ->yangAktif()
                    ->whereKeyNot($gtk->ptk_id)
                    ->whereNotNull('kode_guru')
                    ->get(['ptk_id', 'nama', 'gelar_depan', 'gelar_belakang', 'kode_guru'])
                    ->first(fn (Gtk $lain): bool => mb_strtolower($lain->kode_guru) === mb_strtolower($nilai));

                if ($pemilik !== null) {
                    $gagal("Kode guru sudah dipakai oleh {$pemilik->nama_lengkap}.");
                }
            }],
        ], attributes: ['kodeGuru' => 'kode guru']);

        $gtk->update(['kode_guru' => $this->kodeGuru !== '' ? $this->kodeGuru : null]);

        unset($this->detail, $this->gtk);
        $this->dispatch('toast', pesan: $gtk->kode_guru ? "Kode guru {$gtk->kode_guru} disimpan." : 'Kode guru dihapus.');
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Data GTK</h1>
            <p class="mt-1 text-sm text-slate-500">Guru dan tenaga kependidikan dari Dapodik. Gelar dan kode guru diisi di sini dan tidak ditimpa sinkron.</p>
        </div>
        <span class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-slate-600 ring-1 ring-slate-200">{{ number_format($this->gtk->total(), 0, ',', '.') }} GTK</span>
    </div>

    <div class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 md:grid-cols-[1fr_auto_auto]">
        <label class="sr-only" for="cari">Cari GTK</label>
        <input id="cari" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama, NIP, NUPTK, atau kode guru..."
            class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">

        <label class="sr-only" for="jenis">Jenis PTK</label>
        <select id="jenis" wire:model.live="jenis" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua jenis</option>
            @foreach ($this->daftarJenis as $item)
                <option value="{{ $item }}">{{ $item }}</option>
            @endforeach
        </select>

        <label class="sr-only" for="status">Status</label>
        <select id="status" wire:model.live="status" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
            <option value="semua">Semua status</option>
        </select>
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div wire:loading.flex wire:target="cari,jenis,status,gotoPage,nextPage,previousPage"
            class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if ($this->gtk->isEmpty())
            <div class="px-6 py-16 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-sisfo.ikon nama="users" class="size-6" />
                </span>
                @if ($cari !== '' || $jenis !== '' || $status !== 'aktif')
                    <p class="mt-3 font-semibold text-slate-800">Tidak ada GTK yang cocok</p>
                    <p class="mt-1 text-sm text-slate-500">Coba ubah kata kunci atau filter.</p>
                @else
                    <p class="mt-3 font-semibold text-slate-800">Belum ada data GTK</p>
                    <p class="mt-1 text-sm text-slate-500">Jalankan Sinkron Dapodik untuk mengisi data.</p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Kode</th>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">NIP / NUPTK</th>
                            <th scope="col" class="px-4 py-3">Jenis / Jabatan</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Akun</th>
                            <th scope="col" class="px-4 py-3 text-right"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->gtk as $item)
                            <tr wire:key="gtk-{{ $item->ptk_id }}" class="hover:bg-slate-50/60">
                                <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-700">{{ $item->kode_guru ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ $item->nama_lengkap }}</p>
                                    <p class="text-xs text-slate-500">{{ $item->status_kepegawaian ?? '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $item->nip ?? '—' }}<span class="text-slate-400"> / {{ $item->nuptk ?? '—' }}</span></td>
                                <td class="px-4 py-3 text-slate-600">{{ $item->jenis_ptk ?? '—' }}<span class="block text-xs text-slate-400">{{ $item->jabatan_ptk }}</span></td>
                                <td class="px-4 py-3">
                                    @if ($item->aktif)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">Aktif</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ isset($this->punyaAkun[$item->ptk_id]) ? 'Sudah' : 'Belum' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button" wire:click="buka('{{ $item->ptk_id }}')" wire:loading.attr="disabled" wire:target="buka('{{ $item->ptk_id }}')"
                                        class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
                                        <span wire:loading.remove wire:target="buka('{{ $item->ptk_id }}')">Detail</span>
                                        <span wire:loading wire:target="buka('{{ $item->ptk_id }}')">Memuat...</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->gtk->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $this->gtk->links() }}</div>
            @endif
        @endif
    </div>

    @if ($this->detail)
        @php $gtk = $this->detail; @endphp
        <div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="judul-detail"
            x-data x-on:keydown.escape.window="$wire.tutup()">
            <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm" wire:click="tutup"></div>
            <div class="relative flex h-full w-full max-w-lg flex-col bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h2 id="judul-detail" class="text-lg font-bold text-slate-900">{{ $gtk->nama_lengkap }}</h2>
                        <p class="text-sm text-slate-500">{{ $gtk->jenis_ptk ?? 'GTK' }} · {{ $gtk->aktif ? 'Aktif' : 'Nonaktif' }}</p>
                    </div>
                    <button type="button" wire:click="tutup" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup detail">
                        <x-sisfo.ikon nama="x-mark" class="size-5" />
                    </button>
                </div>
                <div class="flex-1 space-y-6 overflow-y-auto px-6 py-5 text-sm">
                    @can(\App\Modules\Admin\Enums\IzinAdmin::KelolaMaster->value)
                        <section class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Gelar (diisi lokal)</h3>
                            <form wire:submit="simpanGelar" class="mt-3 space-y-3">
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="gelarDepan" class="block text-xs font-medium text-slate-600">Gelar depan</label>
                                        <input id="gelarDepan" type="text" wire:model.live.debounce.300ms="gelarDepan" placeholder="mis. Drs." maxlength="50"
                                            class="mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                        @error('gelarDepan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="gelarBelakang" class="block text-xs font-medium text-slate-600">Gelar belakang</label>
                                        <input id="gelarBelakang" type="text" wire:model.live.debounce.300ms="gelarBelakang" placeholder="mis. S.Pd., M.Kom." maxlength="50"
                                            class="mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                        @error('gelarBelakang') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                <p class="text-xs text-slate-500">Pratinjau: <span class="font-semibold text-slate-800">{{ $this->pratinjauNama }}</span></p>
                                <button type="submit" wire:loading.attr="disabled" wire:target="simpanGelar"
                                    class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="simpanGelar">Simpan gelar</span>
                                    <span wire:loading wire:target="simpanGelar">Menyimpan...</span>
                                </button>
                            </form>
                        </section>
                        <section class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kode guru (diisi lokal)</h3>
                            <form wire:submit="simpanKodeGuru" class="mt-3 flex items-start gap-2">
                                <div class="min-w-0 flex-1">
                                    <label for="kodeGuru" class="sr-only">Kode guru</label>
                                    <input id="kodeGuru" type="text" wire:model="kodeGuru" placeholder="Kosongkan untuk menghapus" maxlength="20"
                                        class="w-full rounded-lg border-0 bg-white px-3 py-2 ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                    @error('kodeGuru') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <button type="submit" wire:loading.attr="disabled" wire:target="simpanKodeGuru"
                                    class="shrink-0 rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="simpanKodeGuru">Simpan kode</span>
                                    <span wire:loading wire:target="simpanKodeGuru">Menyimpan...</span>
                                </button>
                            </form>
                        </section>
                    @endcan
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Identitas</h3>
                        <dl class="mt-2 divide-y divide-slate-100">
                            @include('admin::partials.master.baris-detail', ['label' => 'Nama di Dapodik', 'nilai' => $gtk->nama])
                            @include('admin::partials.master.baris-detail', ['label' => 'NIP', 'nilai' => $gtk->nip])
                            @include('admin::partials.master.baris-detail', ['label' => 'NUPTK', 'nilai' => $gtk->nuptk])
                            @include('admin::partials.master.baris-detail', ['label' => 'NIK', 'nilai' => $gtk->nik])
                            @include('admin::partials.master.baris-detail', ['label' => 'Jenis kelamin', 'nilai' => $gtk->jenis_kelamin === 'L' ? 'Laki-laki' : ($gtk->jenis_kelamin === 'P' ? 'Perempuan' : null)])
                            @include('admin::partials.master.baris-detail', ['label' => 'Tempat, tgl lahir', 'nilai' => collect([$gtk->tempat_lahir, $gtk->tanggal_lahir?->translatedFormat('d F Y')])->filter()->implode(', ')])
                            @include('admin::partials.master.baris-detail', ['label' => 'Agama', 'nilai' => $gtk->agama])
                        </dl>
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kepegawaian</h3>
                        <dl class="mt-2 divide-y divide-slate-100">
                            @include('admin::partials.master.baris-detail', ['label' => 'Jabatan', 'nilai' => $gtk->jabatan_ptk])
                            @include('admin::partials.master.baris-detail', ['label' => 'Status', 'nilai' => $gtk->status_kepegawaian])
                            @include('admin::partials.master.baris-detail', ['label' => 'Pangkat/gol.', 'nilai' => $gtk->pangkat_golongan])
                            @include('admin::partials.master.baris-detail', ['label' => 'Pendidikan', 'nilai' => collect([$gtk->pendidikan_terakhir, $gtk->bidang_studi_terakhir])->filter()->implode(' · ')])
                            @include('admin::partials.master.baris-detail', ['label' => 'PTK induk', 'nilai' => $gtk->ptk_induk ? 'Ya' : 'Tidak'])
                            @include('admin::partials.master.baris-detail', ['label' => 'Akun Sisfo', 'nilai' => $this->akunDetail ? $this->akunDetail->username.($this->akunDetail->aktif ? '' : ' (nonaktif)') : 'Belum punya akun'])
                        </dl>
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kontak</h3>
                        <dl class="mt-2 divide-y divide-slate-100">
                            @include('admin::partials.master.baris-detail', ['label' => 'Email', 'nilai' => $gtk->email])
                            @include('admin::partials.master.baris-detail', ['label' => 'Email lain', 'nilai' => $gtk->email_alternatif])
                            @include('admin::partials.master.baris-detail', ['label' => 'HP', 'nilai' => $gtk->no_hp])
                        </dl>
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Wali / pembina rombel</h3>
                        <ul class="mt-2 space-y-1.5">
                            @forelse ($gtk->rombel as $item)
                                <li class="flex justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2">
                                    <span class="font-medium text-slate-900">{{ $item->nama }}</span>
                                    <span class="text-slate-500">{{ $item->jenis_rombel === \App\Modules\Master\Models\Rombel::JENIS_EKSKUL ? 'Ekskul' : 'Kelas' }} · {{ $item->semester_id }}</span>
                                </li>
                            @empty
                                <li class="text-slate-500">Tidak menjadi wali atau pembina.</li>
                            @endforelse
                        </ul>
                    </section>
                </div>
            </div>
        </div>
    @endif
</div>
