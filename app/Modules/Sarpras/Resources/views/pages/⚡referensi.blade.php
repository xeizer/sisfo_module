<?php

use App\Modules\Master\Models\Jurusan;
use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Enums\JenisLokasi;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Kategori dan lokasi penyimpanan Sarpras. Semua pemilik akses Sarpras bisa melihat; mengubah butuh izin
 * sarpras.referensi.kelola. Yang masih dipakai barang/unit tidak bisa dihapus, hanya dinonaktifkan.
 */
new #[Layout('sarpras::layouts.app')] #[Title('Kategori & Lokasi')] class extends Component
{
    /** "kategori" atau "lokasi" saat form terbuka. */
    #[Locked]
    public ?string $form = null;

    #[Locked]
    public ?int $idUbah = null;

    public string $nama = '';

    public string $kelompokJurusan = '';

    public string $jenisLokasi = 'lainnya';

    public bool $tampilBeranda = false;

    public bool $aktif = true;

    public function bukaForm(string $jenis, ?int $id = null): void
    {
        $this->authorize(IzinSarpras::KelolaReferensi->value);
        abort_unless(in_array($jenis, ['kategori', 'lokasi'], true), 404);

        $this->resetValidation();
        $this->reset('nama', 'kelompokJurusan', 'jenisLokasi', 'tampilBeranda', 'aktif', 'idUbah');
        $this->form = $jenis;

        if ($id === null) {
            return;
        }

        $model = $jenis === 'kategori' ? Kategori::query()->findOrFail($id) : Lokasi::query()->findOrFail($id);
        $this->idUbah = $model->id;
        $this->nama = $model->nama;
        $this->kelompokJurusan = (string) $model->kelompok_jurusan;
        $this->aktif = $model->aktif;

        if ($model instanceof Kategori) {
            $this->tampilBeranda = $model->tampil_beranda;
        } else {
            $this->jenisLokasi = $model->jenis->value;
        }
    }

    public function tutupForm(): void
    {
        $this->form = null;
    }

    public function simpan(): void
    {
        $this->authorize(IzinSarpras::KelolaReferensi->value);

        $kategori = $this->form === 'kategori';
        $this->nama = preg_replace('/\s+/', ' ', trim($this->nama));

        $valid = $this->validate([
            'nama' => ['required', 'string', 'max:'.($kategori ? 60 : 100), function (string $atribut, string $nilai, Closure $gagal) use ($kategori): void {
                $model = $kategori ? Kategori::query() : Lokasi::query();
                $kembar = $model->whereKeyNot($this->idUbah ?? 0)->pluck('nama')->contains(fn (string $nama): bool => mb_strtolower($nama) === mb_strtolower($nilai));
                if ($kembar) {
                    $gagal('Nama ini sudah dipakai.');
                }
            }],
            'kelompokJurusan' => ['nullable', 'string', Rule::in($this->pilihanKelompok)],
            'jenisLokasi' => [Rule::requiredIf(! $kategori), Rule::enum(JenisLokasi::class)],
            'tampilBeranda' => ['boolean'],
            'aktif' => ['boolean'],
        ], [], ['kelompokJurusan' => 'kelompok jurusan']);

        $data = ['nama' => $valid['nama'], 'kelompok_jurusan' => filled($valid['kelompokJurusan']) ? $valid['kelompokJurusan'] : null, 'aktif' => $valid['aktif']];

        if ($kategori) {
            $data['tampil_beranda'] = $valid['tampilBeranda'];
            $this->idUbah ? Kategori::query()->findOrFail($this->idUbah)->update($data) : Kategori::query()->create([...$data, 'urutan' => (int) Kategori::query()->max('urutan') + 1]);
        } else {
            $data['jenis'] = $valid['jenisLokasi'];
            $this->idUbah ? Lokasi::query()->findOrFail($this->idUbah)->update($data) : Lokasi::query()->create($data);
        }

        $pesan = ($kategori ? 'Kategori' : 'Lokasi').' "'.$valid['nama'].'" '.($this->idUbah ? 'diperbarui.' : 'ditambahkan.');
        $this->form = null;
        unset($this->daftarKategori, $this->daftarLokasi);
        $this->dispatch('toast', pesan: $pesan);
    }

    public function alihkanBeranda(int $id): void
    {
        $this->authorize(IzinSarpras::KelolaReferensi->value);

        $kategori = Kategori::query()->findOrFail($id);
        $kategori->update(['tampil_beranda' => ! $kategori->tampil_beranda]);
        unset($this->daftarKategori);
        $this->dispatch('toast', pesan: "\"{$kategori->nama}\" ".($kategori->tampil_beranda ? 'ditampilkan di' : 'disembunyikan dari').' beranda.');
    }

    public function hapus(string $jenis, int $id): void
    {
        $this->authorize(IzinSarpras::KelolaReferensi->value);

        if ($jenis === 'kategori') {
            $model = Kategori::query()->withCount('barang')->findOrFail($id);
            $dipakai = $model->barang_count > 0;
        } elseif ($jenis === 'lokasi') {
            $model = Lokasi::query()->withCount('unit')->findOrFail($id);
            $dipakai = $model->unit_count > 0;
        } else {
            abort(404);
        }

        if ($dipakai) {
            $this->dispatch('toast', pesan: "\"{$model->nama}\" masih dipakai, jadi tidak bisa dihapus. Nonaktifkan saja.", jenis: 'peringatan');

            return;
        }

        $model->delete();
        unset($this->daftarKategori, $this->daftarLokasi);
        $this->dispatch('toast', pesan: "\"{$model->nama}\" dihapus.");
    }

    /**
     * @return Collection<int, Kategori>
     */
    #[Computed]
    public function daftarKategori(): Collection
    {
        return Kategori::query()
            ->withCount('barang')
            ->addSelect(['jumlah_unit' => Unit::query()->selectRaw('coalesce(sum(jumlah), 0)')
                ->where('status', 'aktif')
                ->whereIn('barang_id', fn ($q) => $q->select('barang_id')->from('sarpras_barang_kategori')->whereColumn('kategori_id', 'sarpras_kategori.id'))])
            ->orderBy('urutan')->orderBy('nama')->get();
    }

    /**
     * @return Collection<int, Lokasi>
     */
    #[Computed]
    public function daftarLokasi(): Collection
    {
        return Lokasi::query()
            ->withSum(['unit as jumlah_unit' => fn (Builder $q) => $q->yangAktif()], 'jumlah')
            ->withCount('unit')
            ->orderBy('jenis')->orderBy('nama')->get();
    }

    /**
     * Kelompok jurusan dari Data Master (boleh kosong).
     *
     * @return list<string>
     */
    #[Computed]
    public function pilihanKelompok(): array
    {
        return Jurusan::query()->whereNotNull('kelompok')->where('kelompok', '!=', '')->distinct()->orderBy('kelompok')->pluck('kelompok')->all();
    }
};
?>

@php
    $bolehKelola = auth()->user()->can(IzinSarpras::KelolaReferensi->value);
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $kelasKepala = 'bg-slate-50 text-left text-xs font-semibold tracking-wider text-slate-500 uppercase';
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Kategori & Lokasi</h1>
        <p class="mt-1 text-sm text-slate-500">Yang masih dipakai barang tidak bisa dihapus, hanya dinonaktifkan (tidak muncul di pilihan baru).</p>
    </div>

    <div class="grid gap-5 xl:grid-cols-2">
        <div class="h-fit overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 p-4">
                <div>
                    <h2 class="font-bold text-slate-900">Kategori</h2>
                    <p class="text-xs text-slate-500">"Beranda" = jumlah unitnya tampil di halaman depan sekolah (yang 0 disembunyikan).</p>
                </div>
                @if ($bolehKelola)
                    <button type="button" wire:click="bukaForm('kategori')" class="shrink-0 rounded-lg bg-utama-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-utama-700">+ Kategori</button>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="{{ $kelasKepala }}"><tr><th class="px-4 py-2.5">Nama</th><th class="px-4 py-2.5 text-right">Unit</th><th class="px-4 py-2.5">Beranda</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($this->daftarKategori as $kategori)
                            <tr wire:key="kategori-{{ $kategori->id }}" @class(['opacity-50' => ! $kategori->aktif])>
                                <td class="px-4 py-2.5 font-medium text-slate-900">
                                    {{ $kategori->nama }}
                                    @if ($kategori->kelompok_jurusan) <span class="text-[11px] font-normal text-slate-400">· jurusan</span> @endif
                                    @unless ($kategori->aktif) <span class="text-[11px] font-normal text-slate-400">· nonaktif</span> @endunless
                                </td>
                                <td class="px-4 py-2.5 text-right">{{ number_format((int) $kategori->jumlah_unit, 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5">
                                    <button type="button" role="switch" aria-checked="{{ $kategori->tampil_beranda ? 'true' : 'false' }}" aria-label="Tampilkan {{ $kategori->nama }} di beranda"
                                        @if ($bolehKelola) wire:click="alihkanBeranda({{ $kategori->id }})" wire:loading.attr="disabled" wire:target="alihkanBeranda({{ $kategori->id }})" @else disabled @endif
                                        class="inline-flex h-5 w-9 items-center rounded-full p-0.5 transition {{ $kategori->tampil_beranda ? 'bg-utama-600' : 'bg-slate-300' }} disabled:cursor-not-allowed">
                                        <span class="size-4 rounded-full bg-white shadow transition {{ $kategori->tampil_beranda ? 'translate-x-4' : '' }}"></span>
                                    </button>
                                </td>
                                <td class="px-4 py-2.5 text-right text-xs whitespace-nowrap">
                                    @if ($bolehKelola)
                                        <button type="button" wire:click="bukaForm('kategori', {{ $kategori->id }})" class="font-semibold text-utama-700 hover:underline">Ubah</button>
                                        @if ($kategori->barang_count === 0)
                                            <button type="button" wire:loading.attr="disabled" wire:target="hapus('kategori', {{ $kategori->id }})"
                                                x-on:click="$dispatch('konfirmasi', {
                                                    judul: 'Hapus kategori?',
                                                    pesan: @js('Kategori "'.$kategori->nama.'" akan dihapus. Tindakan ini tidak bisa dibatalkan.'),
                                                    tombol: 'Ya, hapus',
                                                    bahaya: true,
                                                    aksi: () => $wire.hapus('kategori', {{ $kategori->id }}),
                                                })"
                                                class="ml-2 font-semibold text-rose-700 hover:underline disabled:opacity-50">Hapus</button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-sm text-slate-400">Belum ada kategori.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="h-fit overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 p-4">
                <div>
                    <h2 class="font-bold text-slate-900">Lokasi penyimpanan</h2>
                    <p class="text-xs text-slate-500">Diisi awal dari nama ruang rombel Dapodik dan ruang kantor umum.</p>
                </div>
                @if ($bolehKelola)
                    <button type="button" wire:click="bukaForm('lokasi')" class="shrink-0 rounded-lg bg-utama-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-utama-700">+ Lokasi</button>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="{{ $kelasKepala }}"><tr><th class="px-4 py-2.5">Nama</th><th class="px-4 py-2.5">Jenis</th><th class="px-4 py-2.5">Jurusan</th><th class="px-4 py-2.5 text-right">Unit</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($this->daftarLokasi as $lokasi)
                            <tr wire:key="lokasi-{{ $lokasi->id }}" @class(['opacity-50' => ! $lokasi->aktif])>
                                <td class="px-4 py-2.5 font-medium text-slate-900">
                                    <a href="{{ route('sarpras.beranda', ['lokasi' => $lokasi->id]) }}" wire:navigate class="hover:text-utama-700">{{ $lokasi->nama }}</a>
                                    @unless ($lokasi->aktif) <span class="text-[11px] font-normal text-slate-400">· nonaktif</span> @endunless
                                </td>
                                <td class="px-4 py-2.5 text-xs text-slate-500">{{ $lokasi->jenis->label() }}</td>
                                <td class="px-4 py-2.5 text-xs">{{ $lokasi->kelompok_jurusan ?? '' }}</td>
                                <td class="px-4 py-2.5 text-right">{{ number_format((int) $lokasi->jumlah_unit, 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right text-xs whitespace-nowrap">
                                    @if ($bolehKelola)
                                        <button type="button" wire:click="bukaForm('lokasi', {{ $lokasi->id }})" class="font-semibold text-utama-700 hover:underline">Ubah</button>
                                        @if ($lokasi->unit_count === 0)
                                            <button type="button" wire:loading.attr="disabled" wire:target="hapus('lokasi', {{ $lokasi->id }})"
                                                x-on:click="$dispatch('konfirmasi', {
                                                    judul: 'Hapus lokasi?',
                                                    pesan: @js('Lokasi "'.$lokasi->nama.'" akan dihapus. Tindakan ini tidak bisa dibatalkan.'),
                                                    tombol: 'Ya, hapus',
                                                    bahaya: true,
                                                    aksi: () => $wire.hapus('lokasi', {{ $lokasi->id }}),
                                                })"
                                                class="ml-2 font-semibold text-rose-700 hover:underline disabled:opacity-50">Hapus</button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-sm text-slate-400">Belum ada lokasi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($form !== null)
        <div class="fixed inset-0 z-40 grid place-items-center bg-slate-900/40 p-4" wire:keydown.escape.window="tutupForm">
            <form wire:submit="simpan" class="w-full max-w-md space-y-4 rounded-2xl bg-white p-6 text-sm shadow-xl ring-1 ring-slate-200">
                <p class="text-base font-bold text-slate-900">{{ $idUbah ? 'Ubah' : 'Tambah' }} {{ $form }}</p>
                <div>
                    <label for="nama-referensi" class="font-semibold text-slate-800">Nama</label>
                    <input id="nama-referensi" type="text" wire:model="nama" maxlength="{{ $form === 'kategori' ? 60 : 100 }}" class="{{ $kelasInput }}" autofocus>
                    @error('nama') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                @if ($form === 'lokasi')
                    <div>
                        <label for="jenis-lokasi" class="font-semibold text-slate-800">Jenis</label>
                        <select id="jenis-lokasi" wire:model="jenisLokasi" class="{{ $kelasInput }}">
                            @foreach (JenisLokasi::cases() as $pilihan)
                                <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                            @endforeach
                        </select>
                        @error('jenisLokasi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div>
                    <label for="kelompok-jurusan" class="font-semibold text-slate-800">Kelompok jurusan <span class="font-normal text-slate-400">(opsional)</span></label>
                    <select id="kelompok-jurusan" wire:model="kelompokJurusan" class="{{ $kelasInput }}">
                        <option value="">—</option>
                        @foreach ($this->pilihanKelompok as $pilihan)
                            <option value="{{ $pilihan }}">{{ $pilihan }}</option>
                        @endforeach
                    </select>
                    @error('kelompokJurusan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                @if ($form === 'kategori')
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="tampilBeranda" class="rounded border-slate-300 text-utama-600"> Tampilkan jumlah unit di beranda sekolah</label>
                @endif
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="aktif" class="rounded border-slate-300 text-utama-600"> Aktif (muncul di pilihan)</label>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="tutupForm" class="rounded-lg px-4 py-2 font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="rounded-lg bg-utama-600 px-4 py-2 font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="simpan">Simpan</span>
                        <span wire:loading wire:target="simpan">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
