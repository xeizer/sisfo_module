<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Models\Berita;
use App\Modules\Admin\Models\Pengumuman;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Form tulis/ubah pengumuman. Isi memakai Markdown dengan tab pratinjau, plus lampiran opsional.
 * Slug mengikuti judul selama pengumuman belum tayang, lalu dikunci agar tautan yang sudah dibagikan tetap hidup.
 */
new #[Layout('admin::layouts.app')] #[Title('Tulis pengumuman')] class extends Component
{
    use WithFileUploads;

    private const array JENIS_LAMPIRAN = ['pdf', 'png', 'jpg', 'jpeg'];

    private const string FOLDER_LAMPIRAN = 'pengumuman';

    public ?Pengumuman $pengumuman = null;

    public string $judul = '';

    public string $isi = '';

    public bool $penting = false;

    /** Tanggal dalam zona waktu sekolah, format input datetime-local (Y-m-d\TH:i). */
    public string $terbitPada = '';

    public string $berakhirPada = '';

    public ?TemporaryUploadedFile $lampiran = null;

    public function mount(?Pengumuman $pengumuman = null): void
    {
        $this->authorize(IzinAdmin::KelolaPengumuman->value);

        if ($pengumuman?->exists) {
            $this->pengumuman = $pengumuman;
            $this->judul = $pengumuman->judul;
            $this->isi = $pengumuman->isi;
            $this->penting = $pengumuman->penting;
            $this->terbitPada = $this->keInput($pengumuman->terbit_pada);
            $this->berakhirPada = $this->keInput($pengumuman->berakhir_pada);
        }
    }

    #[Computed]
    public function pratinjauIsi(): string
    {
        return Berita::markdownAman($this->isi);
    }

    #[Computed]
    public function slugTampil(): string
    {
        if ($this->slugTerkunci()) {
            return $this->pengumuman->slug;
        }

        return filled($this->judul) ? Pengumuman::slugUnik($this->judul, $this->pengumuman?->id) : '…';
    }

    public function simpanDraf(): void
    {
        $this->simpan(null);
    }

    /**
     * Terbitkan sekarang, atau pada tanggal yang diisi (masa depan = terjadwal).
     */
    public function terbitkan(): void
    {
        $this->validateOnly('terbitPada', $this->aturan());

        $this->simpan($this->dariInput($this->terbitPada) ?? CarbonImmutable::now());
    }

    public function hapusLampiran(): void
    {
        $this->authorize(IzinAdmin::KelolaPengumuman->value);

        if ($this->pengumuman && filled($this->pengumuman->lampiran)) {
            Storage::disk('public')->delete($this->pengumuman->lampiran);
            $this->pengumuman->update(['lampiran' => null]);
            $this->dispatch('toast', pesan: 'Lampiran dihapus.');
        }
    }

    public function hapus(): void
    {
        $this->authorize(IzinAdmin::KelolaPengumuman->value);

        if (! $this->pengumuman) {
            return;
        }

        if (filled($this->pengumuman->lampiran)) {
            Storage::disk('public')->delete($this->pengumuman->lampiran);
        }

        $this->pengumuman->delete();

        session()->flash('status', "Pengumuman \"{$this->pengumuman->judul}\" dihapus.");
        $this->redirectRoute('admin.pengumuman', navigate: true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function aturan(): array
    {
        return [
            'judul' => ['required', 'string', 'max:200'],
            'isi' => ['required', 'string', 'max:50000'],
            'penting' => ['boolean'],
            'terbitPada' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'berakhirPada' => ['nullable', 'date_format:Y-m-d\TH:i', ...(filled($this->terbitPada) ? ['after:terbitPada'] : [])],
            'lampiran' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_LAMPIRAN), 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'judul' => 'judul',
            'isi' => 'isi pengumuman',
            'terbitPada' => 'tanggal terbit',
            'berakhirPada' => 'tanggal berakhir',
            'lampiran' => 'lampiran',
        ];
    }

    private function simpan(?CarbonImmutable $terbit): void
    {
        $this->authorize(IzinAdmin::KelolaPengumuman->value);

        $data = $this->validate($this->aturan());

        $pengumuman = $this->pengumuman ?? new Pengumuman(['penulis_id' => auth()->id()]);
        $slugTerkunci = $this->slugTerkunci();
        $lampiranLama = $pengumuman->lampiran;

        $pengumuman->fill([
            'judul' => trim($data['judul']),
            'isi' => $data['isi'],
            'penting' => $data['penting'],
            'terbit_pada' => $terbit,
            'berakhir_pada' => $this->dariInput($data['berakhirPada']),
        ]);

        if (! $slugTerkunci) {
            $pengumuman->slug = Pengumuman::slugUnik($pengumuman->judul, $pengumuman->id);
        }

        if ($this->lampiran instanceof TemporaryUploadedFile) {
            $pengumuman->lampiran = $this->lampiran->store(self::FOLDER_LAMPIRAN, 'public');
        }

        $baru = ! $pengumuman->exists;
        $pengumuman->save();

        if ($this->lampiran && filled($lampiranLama) && $lampiranLama !== $pengumuman->lampiran) {
            Storage::disk('public')->delete($lampiranLama);
        }
        $this->lampiran = null;

        $pesan = match ($pengumuman->status()) {
            Pengumuman::DRAF => 'Pengumuman disimpan sebagai draf.',
            Pengumuman::TERJADWAL => 'Pengumuman dijadwalkan terbit '.$pengumuman->terbit_pada->timezone(config('sisfo.zona_waktu'))->translatedFormat('d M Y, H:i').'.',
            Pengumuman::BERAKHIR => 'Pengumuman disimpan, tetapi tanggal berakhirnya sudah lewat sehingga tidak tampil di daftar publik.',
            default => 'Pengumuman diterbitkan.',
        };
        $jenis = $pengumuman->status() === Pengumuman::BERAKHIR ? 'peringatan' : 'berhasil';

        if ($baru) {
            session()->flash($jenis === 'peringatan' ? 'peringatan' : 'status', $pesan);
            $this->redirectRoute('admin.pengumuman.ubah', ['pengumuman' => $pengumuman], navigate: true);

            return;
        }

        $this->pengumuman = $pengumuman->refresh();
        $this->terbitPada = $this->keInput($pengumuman->terbit_pada);
        $this->dispatch('toast', pesan: $pesan, jenis: $jenis);
    }

    /**
     * Slug dikunci bila pengumuman sudah pernah tayang (terbit, termasuk yang sudah berakhir).
     */
    private function slugTerkunci(): bool
    {
        return $this->pengumuman !== null
            && in_array($this->pengumuman->status(), [Pengumuman::TERBIT, Pengumuman::BERAKHIR], true);
    }

    private function keInput(?CarbonInterface $waktu): string
    {
        return $waktu?->timezone(config('sisfo.zona_waktu'))->format('Y-m-d\TH:i') ?? '';
    }

    private function dariInput(?string $nilai): ?CarbonImmutable
    {
        return filled($nilai)
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $nilai, config('sisfo.zona_waktu'))->utc()
            : null;
    }
};
?>

@php
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $status = $pengumuman?->status() ?? Pengumuman::DRAF;
    $sudahTayang = in_array($status, [Pengumuman::TERBIT, Pengumuman::BERAKHIR], true);
    $labelStatus = ['draf' => 'Draf', 'terjadwal' => 'Terjadwal', 'terbit' => 'Berlaku', 'berakhir' => 'Berakhir'][$status];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('admin.pengumuman') }}" wire:navigate class="text-xs font-semibold text-utama-700 hover:underline">← Daftar pengumuman</a>
            <h1 class="mt-1 text-xl font-extrabold tracking-tight text-slate-900">{{ $pengumuman ? 'Ubah pengumuman' : 'Tulis pengumuman' }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:loading.attr="disabled" wire:target="simpanDraf,terbitkan,lampiran"
                class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 disabled:opacity-50"
                @if ($sudahTayang)
                    x-on:click="$dispatch('konfirmasi', {
                        judul: 'Jadikan draf?',
                        pesan: 'Pengumuman akan hilang dari halaman publik sampai diterbitkan lagi.',
                        tombol: 'Ya, jadikan draf',
                        aksi: () => $wire.simpanDraf(),
                    })"
                @else
                    wire:click="simpanDraf"
                @endif>
                <span wire:loading.remove wire:target="simpanDraf">{{ $sudahTayang ? 'Jadikan draf' : 'Simpan draf' }}</span>
                <span wire:loading wire:target="simpanDraf">Menyimpan...</span>
            </button>
            <button type="button" wire:click="terbitkan" wire:loading.attr="disabled" wire:target="simpanDraf,terbitkan,lampiran"
                class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:opacity-50">
                <span wire:loading.remove wire:target="terbitkan">{{ $sudahTayang ? 'Simpan perubahan' : 'Terbitkan' }}</span>
                <span wire:loading wire:target="terbitkan">Menyimpan...</span>
            </button>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-4 rounded-2xl bg-white p-6 text-sm shadow-sm ring-1 ring-slate-200/70">
            <div>
                <label for="judul" class="font-semibold text-slate-800">Judul</label>
                <input id="judul" type="text" wire:model.live.debounce.500ms="judul" maxlength="200" class="{{ $kelasInput }} text-base font-semibold">
                <p class="mt-1 break-all text-xs text-slate-500">
                    Alamat: {{ config('sisfo.domain') }}/pengumuman/<b>{{ $this->slugTampil }}</b>
                    @if ($sudahTayang) <span class="text-slate-400">(terkunci karena sudah terbit)</span> @endif
                </p>
                @error('judul') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-200">
                <input type="checkbox" wire:model="penting" class="mt-0.5 size-4 rounded border-amber-300 text-amber-600">
                <span>
                    <span class="font-semibold text-amber-900">Tandai penting</span>
                    <span class="block text-xs text-amber-800">Tampil paling atas di daftar, dan yang terbaru tampil sebagai pita kuning di beranda.</span>
                </span>
            </label>

            <div x-data="{ tab: 'tulis' }">
                <div class="flex items-end justify-between gap-3">
                    <label for="isi" class="font-semibold text-slate-800">Isi</label>
                    <div class="flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold" role="tablist">
                        <button type="button" role="tab" :aria-selected="tab === 'tulis'" @click="tab = 'tulis'"
                            :class="tab === 'tulis' ? 'bg-white shadow text-slate-900' : 'text-slate-500'" class="rounded-md px-3 py-1">Tulis</button>
                        <button type="button" role="tab" :aria-selected="tab === 'pratinjau'" @click="tab = 'pratinjau'; $wire.$refresh()"
                            :class="tab === 'pratinjau' ? 'bg-white shadow text-slate-900' : 'text-slate-500'" class="rounded-md px-3 py-1">Pratinjau</button>
                    </div>
                </div>
                <textarea id="isi" x-show="tab === 'tulis'" wire:model="isi" rows="12" maxlength="50000"
                    class="{{ $kelasInput }} font-mono text-[13px] leading-6"></textarea>
                <div x-show="tab === 'pratinjau'" x-cloak class="mt-1 min-h-48 rounded-lg p-4 ring-1 ring-slate-200">
                    <div wire:loading.delay wire:target="$refresh" class="text-xs text-slate-500">Memuat pratinjau...</div>
                    @if (blank($isi))
                        <p class="text-slate-400">Belum ada isi.</p>
                    @else
                        <div class="kabar-isi text-[15px] leading-7 text-slate-700">{!! $this->pratinjauIsi !!}</div>
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Format: <code>**tebal**</code>, <code>*miring*</code>, <code>## Subjudul</code>, <code>- daftar</code>, <code>1. daftar bernomor</code>, <code>&gt; kutipan</code>, <code>[teks](https://…)</code>. Baris kosong = paragraf baru. HTML tidak didukung.
                </p>
                @error('isi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-5 text-sm shadow-sm ring-1 ring-slate-200/70">
                <p class="font-semibold text-slate-800">Penerbitan</p>
                <label for="terbitPada" class="mt-3 block text-xs text-slate-600">Tanggal terbit</label>
                <input id="terbitPada" type="datetime-local" wire:model="terbitPada" class="{{ $kelasInput }}">
                <p class="mt-1 text-xs text-slate-500">Kosongkan untuk terbit sekarang. Tanggal yang akan datang = terjadwal.</p>
                @error('terbitPada') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror

                <label for="berakhirPada" class="mt-3 block text-xs text-slate-600">Berlaku sampai <span class="text-slate-400">(opsional)</span></label>
                <input id="berakhirPada" type="datetime-local" wire:model="berakhirPada" class="{{ $kelasInput }}">
                <p class="mt-1 text-xs text-slate-500">Setelah lewat, pengumuman hilang dari daftar tetapi tautannya tetap bisa dibuka.</p>
                @error('berakhirPada') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror

                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">Status: <b>{{ $labelStatus }}</b></p>
                @if ($sudahTayang)
                    <a href="{{ route('home.pengumuman.show', $pengumuman->slug) }}" target="_blank" rel="noopener" class="mt-2 inline-block text-xs font-semibold text-utama-700 hover:underline">Lihat di halaman publik ↗</a>
                @endif
            </div>

            <div class="rounded-2xl bg-white p-5 text-sm shadow-sm ring-1 ring-slate-200/70">
                <p class="font-semibold text-slate-800">Lampiran <span class="font-normal text-slate-500">(opsional)</span></p>
                @if ($pengumuman?->lampiran && ! $lampiran)
                    <a href="{{ $pengumuman->urlLampiran() }}" target="_blank" rel="noopener" class="mt-3 flex items-center gap-3 rounded-lg bg-slate-50 p-3 ring-1 ring-slate-200 hover:ring-utama-300">
                        <span class="flex size-9 items-center justify-center rounded-lg bg-rose-50 text-[10px] font-extrabold text-rose-700">{{ $pengumuman->jenisLampiran() }}</span>
                        <span class="text-xs font-semibold text-slate-700">Lihat lampiran ↗</span>
                    </a>
                @endif
                <input type="file" wire:model="lampiran" accept="application/pdf,image/png,image/jpeg" class="mt-2 block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-utama-50 file:px-3 file:py-2 file:font-semibold file:text-utama-700">
                <p class="mt-1 text-xs text-slate-500">PDF/JPG/PNG, maks. 5 MB. Tersimpan saat pengumuman disimpan dan menggantikan lampiran lama. <span wire:loading wire:target="lampiran">Mengunggah...</span></p>
                @error('lampiran') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                @if ($pengumuman?->lampiran && ! $lampiran)
                    <button type="button" wire:loading.attr="disabled" wire:target="hapusLampiran"
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Hapus lampiran?',
                            pesan: 'Lampiran pengumuman ini dihapus dari server.',
                            tombol: 'Ya, hapus',
                            bahaya: true,
                            aksi: () => $wire.hapusLampiran(),
                        })"
                        class="mt-2 text-xs font-semibold text-rose-700 hover:underline">Hapus lampiran</button>
                @endif
            </div>

            @if ($pengumuman)
                <button type="button"
                    x-on:click="$dispatch('konfirmasi', {
                        judul: 'Hapus pengumuman?',
                        pesan: 'Pengumuman ini dihapus. Lampirannya ikut dihapus dan tidak bisa dikembalikan.',
                        tombol: 'Ya, hapus',
                        bahaya: true,
                        aksi: () => $wire.hapus(),
                    })"
                    wire:loading.attr="disabled" wire:target="hapus" class="w-full rounded-lg py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50">
                    <span wire:loading.remove wire:target="hapus">Hapus pengumuman</span>
                    <span wire:loading wire:target="hapus">Menghapus...</span>
                </button>
            @endif
        </div>
    </div>

    <x-sisfo.gaya-markdown />
</div>
