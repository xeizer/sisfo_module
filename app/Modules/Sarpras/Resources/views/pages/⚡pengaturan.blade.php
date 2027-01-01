<?php

use App\Models\Pengaturan;
use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Services\PembuatKodeInventaris;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Pengaturan Sarpras: prefiks kode inventaris dan kode lokasi daerah (untuk templat impor).
 */
new #[Layout('sarpras::layouts.app')] #[Title('Pengaturan Sarpras')] class extends Component
{
    public string $prefiks = '';

    public string $kodeLokasi = '';

    public function mount(): void
    {
        $this->authorize(IzinSarpras::KelolaReferensi->value);

        $this->prefiks = Pengaturan::ambil(PembuatKodeInventaris::KUNCI_PREFIKS) ?? PembuatKodeInventaris::PREFIKS_BAWAAN;
        $this->kodeLokasi = (string) Pengaturan::ambil(PembuatKodeInventaris::KUNCI_KODE_LOKASI);
    }

    public function simpan(): void
    {
        $this->authorize(IzinSarpras::KelolaReferensi->value);

        $this->prefiks = strtoupper(trim($this->prefiks));
        $this->kodeLokasi = trim($this->kodeLokasi);

        $valid = $this->validate([
            'prefiks' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'kodeLokasi' => ['nullable', 'string', 'max:60', 'regex:/^[0-9A-Za-z.\-]+$/'],
        ], [
            'prefiks.regex' => 'Prefiks hanya boleh huruf dan angka tanpa spasi.',
            'kodeLokasi.regex' => 'Kode lokasi hanya boleh angka, huruf, titik, dan tanda hubung.',
        ], ['kodeLokasi' => 'kode lokasi']);

        Pengaturan::simpan([
            PembuatKodeInventaris::KUNCI_PREFIKS => $valid['prefiks'] === PembuatKodeInventaris::PREFIKS_BAWAAN ? null : $valid['prefiks'],
            PembuatKodeInventaris::KUNCI_KODE_LOKASI => $valid['kodeLokasi'],
        ]);

        $this->dispatch('toast', pesan: 'Pengaturan Sarpras disimpan.');
    }

    /**
     * @return Collection<int, Kategori>
     */
    #[Computed]
    public function kategoriBeranda(): Collection
    {
        return Kategori::query()->where('tampil_beranda', true)->where('aktif', true)->orderBy('urutan')->orderBy('nama')->get(['id', 'nama']);
    }
};
?>

@php
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $contohPrefiks = preg_match('/^[A-Za-z0-9]{1,10}$/', trim($prefiks)) ? strtoupper(trim($prefiks)) : PembuatKodeInventaris::PREFIKS_BAWAAN;
@endphp
<div class="max-w-3xl space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Pengaturan Sarpras</h1>
    </div>

    <form wire:submit="simpan" class="space-y-5 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
        <div>
            <label for="prefiks" class="text-sm font-semibold text-slate-800">Prefiks kode inventaris</label>
            <input id="prefiks" type="text" wire:model.live.debounce.300ms="prefiks" maxlength="10" class="{{ $kelasInput }} max-w-48 font-mono uppercase">
            @error('prefiks') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            <p class="mt-1 text-xs text-slate-500">
                Contoh kode: <span class="font-mono font-semibold text-slate-700">{{ $contohPrefiks }}-{{ now()->year }}-0001</span>.
                Mengubah prefiks hanya berlaku untuk barang baru; kode yang sudah ada tidak diubah. Nomor urut tetap berlanjut per tahun.
            </p>
        </div>
        <div>
            <label for="kode-lokasi" class="text-sm font-semibold text-slate-800">Kode lokasi daerah <span class="font-normal text-slate-400">(opsional)</span></label>
            <input id="kode-lokasi" type="text" wire:model="kodeLokasi" maxlength="60" placeholder="11.01.61.00.110101.00023" class="{{ $kelasInput }} max-w-sm font-mono">
            @error('kodeLokasi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            <p class="mt-1 text-xs text-slate-500">Diisikan otomatis ke kolom "Kode Lokasi" pada templat impor.</p>
        </div>
        <div class="flex justify-end">
            <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:opacity-50">
                <span wire:loading.remove wire:target="simpan">Simpan</span>
                <span wire:loading wire:target="simpan">Menyimpan…</span>
            </button>
        </div>
    </form>

    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
        <h2 class="font-bold text-slate-900">Tampil di beranda sekolah</h2>
        <p class="mt-1 text-sm text-slate-500">Jumlah unit aktif dari kategori berikut tampil di halaman depan. Kategori dengan 0 unit disembunyikan.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            @forelse ($this->kategoriBeranda as $kategori)
                <span class="rounded-full bg-utama-50 px-3 py-1 text-sm font-semibold text-utama-700 ring-1 ring-utama-200">{{ $kategori->nama }}</span>
            @empty
                <p class="text-sm text-slate-400">Belum ada kategori yang dipilih.</p>
            @endforelse
        </div>
        <a href="{{ route('sarpras.referensi') }}" wire:navigate class="mt-3 inline-block text-sm font-semibold text-utama-700 hover:underline">Atur di Kategori & Lokasi ›</a>
    </div>
</div>
