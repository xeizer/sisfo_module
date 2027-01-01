<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Models\Berita;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Form tulis/ubah berita. Isi memakai Markdown dengan tab pratinjau.
 * Slug mengikuti judul selama berita belum tayang, lalu dikunci agar tautan yang sudah dibagikan tetap hidup.
 */
new #[Layout('admin::layouts.app')] #[Title('Tulis berita')] class extends Component
{
    use WithFileUploads;

    private const array JENIS_FOTO = ['png', 'jpg', 'jpeg', 'webp'];

    private const string FOLDER_FOTO = 'berita';

    public ?Berita $berita = null;

    public string $judul = '';

    public string $ringkasan = '';

    public string $isi = '';

    /** Tanggal terbit dalam zona waktu sekolah, format input datetime-local (Y-m-d\TH:i). */
    public string $terbitPada = '';

    public ?TemporaryUploadedFile $fotoSampul = null;

    public function mount(?Berita $berita = null): void
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);

        if ($berita?->exists) {
            $this->berita = $berita;
            $this->judul = $berita->judul;
            $this->ringkasan = (string) $berita->ringkasan;
            $this->isi = $berita->isi;
            $this->terbitPada = $berita->terbit_pada?->timezone(config('sisfo.zona_waktu'))->format('Y-m-d\TH:i') ?? '';
        }
    }

    #[Computed]
    public function pratinjauIsi(): string
    {
        return Berita::markdownAman($this->isi);
    }

    /**
     * Alamat publik yang akan dipakai: slug terkunci bila berita sudah tayang.
     */
    #[Computed]
    public function slugTampil(): string
    {
        if ($this->berita?->status() === Berita::TERBIT) {
            return $this->berita->slug;
        }

        return filled($this->judul) ? Berita::slugUnik($this->judul, $this->berita?->id) : '…';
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

        $terbit = filled($this->terbitPada)
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->terbitPada, config('sisfo.zona_waktu'))->utc()
            : CarbonImmutable::now();

        $this->simpan($terbit);
    }

    public function hapusFotoSampul(): void
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);

        if ($this->berita && filled($this->berita->foto_sampul)) {
            Storage::disk('public')->delete($this->berita->foto_sampul);
            $this->berita->update(['foto_sampul' => null]);
            $this->dispatch('toast', pesan: 'Foto sampul dihapus.');
        }
    }

    public function hapus(): void
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);

        if (! $this->berita) {
            return;
        }

        if (filled($this->berita->foto_sampul)) {
            Storage::disk('public')->delete($this->berita->foto_sampul);
        }

        $this->berita->delete();

        session()->flash('status', "Berita \"{$this->berita->judul}\" dihapus.");
        $this->redirectRoute('admin.berita', navigate: true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function aturan(): array
    {
        return [
            'judul' => ['required', 'string', 'max:200'],
            'ringkasan' => ['nullable', 'string', 'max:300'],
            'isi' => ['required', 'string', 'max:50000'],
            'terbitPada' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'fotoSampul' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:2048', 'dimensions:min_width=600,min_height=300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'judul' => 'judul',
            'ringkasan' => 'ringkasan',
            'isi' => 'isi berita',
            'terbitPada' => 'tanggal terbit',
            'fotoSampul' => 'foto sampul',
        ];
    }

    private function simpan(?CarbonImmutable $terbit): void
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);

        $data = $this->validate($this->aturan());

        $berita = $this->berita ?? new Berita(['penulis_id' => auth()->id()]);
        $slugTerkunci = $berita->exists && $berita->status() === Berita::TERBIT;
        $fotoLama = $berita->foto_sampul;

        $berita->fill([
            'judul' => trim($data['judul']),
            'ringkasan' => filled($data['ringkasan']) ? trim($data['ringkasan']) : null,
            'isi' => $data['isi'],
            'terbit_pada' => $terbit,
        ]);

        if (! $slugTerkunci) {
            $berita->slug = Berita::slugUnik($berita->judul, $berita->id);
        }

        if ($this->fotoSampul instanceof TemporaryUploadedFile) {
            $berita->foto_sampul = $this->fotoSampul->store(self::FOLDER_FOTO, 'public');
        }

        $baru = ! $berita->exists;
        $berita->save();

        if ($this->fotoSampul && filled($fotoLama) && $fotoLama !== $berita->foto_sampul) {
            Storage::disk('public')->delete($fotoLama);
        }
        $this->fotoSampul = null;

        $pesan = match ($berita->status()) {
            Berita::DRAF => 'Berita disimpan sebagai draf.',
            Berita::TERJADWAL => 'Berita dijadwalkan terbit '.$berita->terbit_pada->timezone(config('sisfo.zona_waktu'))->translatedFormat('d M Y, H:i').'.',
            default => 'Berita diterbitkan.',
        };

        if ($baru) {
            session()->flash('status', $pesan);
            $this->redirectRoute('admin.berita.ubah', ['berita' => $berita], navigate: true);

            return;
        }

        $this->berita = $berita->refresh();
        $this->terbitPada = $berita->terbit_pada?->timezone(config('sisfo.zona_waktu'))->format('Y-m-d\TH:i') ?? '';
        $this->dispatch('toast', pesan: $pesan);
    }

    protected function pratinjauFoto(): ?string
    {
        if ($this->fotoSampul && in_array(strtolower($this->fotoSampul->getClientOriginalExtension()), self::JENIS_FOTO, true)) {
            return $this->fotoSampul->temporaryUrl();
        }

        return $this->berita?->urlFotoSampul();
    }
};
?>

@php
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $status = $berita?->status() ?? Berita::DRAF;
    $sudahTayang = $status === Berita::TERBIT;
    $foto = $this->pratinjauFoto();
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('admin.berita') }}" wire:navigate class="text-xs font-semibold text-utama-700 hover:underline">← Daftar berita</a>
            <h1 class="mt-1 text-xl font-extrabold tracking-tight text-slate-900">{{ $berita ? 'Ubah berita' : 'Tulis berita' }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:loading.attr="disabled" wire:target="simpanDraf,terbitkan,fotoSampul"
                class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 disabled:opacity-50"
                @if ($sudahTayang)
                    x-on:click="$dispatch('konfirmasi', {
                        judul: 'Jadikan draf?',
                        pesan: 'Berita akan hilang dari halaman publik sampai diterbitkan lagi.',
                        tombol: 'Ya, jadikan draf',
                        aksi: () => $wire.simpanDraf(),
                    })"
                @else
                    wire:click="simpanDraf"
                @endif>
                <span wire:loading.remove wire:target="simpanDraf">{{ $sudahTayang ? 'Jadikan draf' : 'Simpan draf' }}</span>
                <span wire:loading wire:target="simpanDraf">Menyimpan...</span>
            </button>
            <button type="button" wire:click="terbitkan" wire:loading.attr="disabled" wire:target="simpanDraf,terbitkan,fotoSampul"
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
                    Alamat: {{ config('sisfo.domain') }}/berita/<b>{{ $this->slugTampil }}</b>
                    @if ($sudahTayang) <span class="text-slate-400">(terkunci karena sudah terbit)</span> @endif
                </p>
                @error('judul') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="ringkasan" class="font-semibold text-slate-800">Ringkasan <span class="font-normal text-slate-500">(opsional)</span></label>
                <textarea id="ringkasan" wire:model="ringkasan" rows="2" maxlength="300" class="{{ $kelasInput }}" placeholder="Satu-dua kalimat untuk kartu berita dan pratinjau saat dibagikan"></textarea>
                @error('ringkasan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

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
                <textarea id="isi" x-show="tab === 'tulis'" wire:model="isi" rows="16" maxlength="50000"
                    class="{{ $kelasInput }} font-mono text-[13px] leading-6"></textarea>
                <div x-show="tab === 'pratinjau'" x-cloak class="mt-1 min-h-64 rounded-lg p-4 ring-1 ring-slate-200">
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
                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">Status: <b>{{ ucfirst($status) }}</b></p>
                @if ($sudahTayang)
                    <a href="{{ route('home.berita.show', $berita->slug) }}" target="_blank" rel="noopener" class="mt-2 inline-block text-xs font-semibold text-utama-700 hover:underline">Lihat di halaman publik ↗</a>
                @endif
            </div>

            <div class="rounded-2xl bg-white p-5 text-sm shadow-sm ring-1 ring-slate-200/70">
                <p class="font-semibold text-slate-800">Foto sampul <span class="font-normal text-slate-500">(opsional)</span></p>
                @if ($foto)
                    <img src="{{ $foto }}" alt="Pratinjau foto sampul" class="mt-3 aspect-video w-full rounded-lg object-cover ring-1 ring-slate-200">
                @endif
                <input type="file" wire:model="fotoSampul" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-utama-50 file:px-3 file:py-2 file:font-semibold file:text-utama-700">
                <p class="mt-1 text-xs text-slate-500">JPG/PNG/WebP, maks. 2 MB, minimal 600×300 px. Tersimpan saat berita disimpan. <span wire:loading wire:target="fotoSampul">Mengunggah...</span></p>
                @error('fotoSampul') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                @if ($berita?->foto_sampul && ! $fotoSampul)
                    <button type="button" wire:loading.attr="disabled" wire:target="hapusFotoSampul"
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Hapus foto sampul?',
                            pesan: 'Foto sampul berita ini dihapus dari server.',
                            tombol: 'Ya, hapus',
                            bahaya: true,
                            aksi: () => $wire.hapusFotoSampul(),
                        })"
                        class="mt-2 text-xs font-semibold text-rose-700 hover:underline">Hapus foto sampul</button>
                @endif
            </div>

            @if ($berita)
                <button type="button"
                    x-on:click="$dispatch('konfirmasi', {
                        judul: 'Hapus berita?',
                        pesan: 'Berita ini dihapus. Foto sampulnya ikut dihapus dan tidak bisa dikembalikan.',
                        tombol: 'Ya, hapus',
                        bahaya: true,
                        aksi: () => $wire.hapus(),
                    })"
                    wire:loading.attr="disabled" wire:target="hapus" class="w-full rounded-lg py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50">
                    <span wire:loading.remove wire:target="hapus">Hapus berita</span>
                    <span wire:loading wire:target="hapus">Menghapus...</span>
                </button>
            @endif
        </div>
    </div>

    <x-sisfo.gaya-markdown />
</div>
