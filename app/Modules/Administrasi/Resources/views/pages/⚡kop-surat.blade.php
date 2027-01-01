<?php

use App\Models\Pengaturan;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Services\PembuatPdf;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Pengaturan kop surat: empat baris teks dan logo kiri/kanan (disk public, nama dari server).
 * Logo kosong memakai bawaan: Pemprov Kalbar (kiri) dan logo sekolah (kanan).
 */
new #[Layout('administrasi::layouts.app')] #[Title('Kop Surat')] class extends Component
{
    use WithFileUploads;

    private const string FOLDER_LOGO = 'administrasi/kop';

    /** @var list<string> */
    public array $baris = [];

    public ?TemporaryUploadedFile $logoKiri = null;

    public ?TemporaryUploadedFile $logoKanan = null;

    public function mount(): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $this->isiBaris();
    }

    public function simpan(): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);

        $this->validate([
            'baris' => ['required', 'array', 'size:4'],
            'baris.*' => ['required', 'string', 'max:150'],
            'logoKiri' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=100,min_height=100'],
            'logoKanan' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=100,min_height=100'],
        ], attributes: [
            'baris.0' => 'baris 1', 'baris.1' => 'baris 2', 'baris.2' => 'baris 3', 'baris.3' => 'baris 4',
            'logoKiri' => 'logo kiri', 'logoKanan' => 'logo kanan',
        ]);

        $nilai = array_combine(array_keys(PembuatPdf::KOP_BAWAAN), array_map('trim', $this->baris));

        foreach ([PembuatPdf::KOP_LOGO_KIRI => $this->logoKiri, PembuatPdf::KOP_LOGO_KANAN => $this->logoKanan] as $kunci => $berkas) {
            if ($berkas instanceof TemporaryUploadedFile) {
                $this->hapusBerkas(Pengaturan::ambil($kunci));
                $nilai[$kunci] = $berkas->store(self::FOLDER_LOGO, 'public');
            }
        }

        Pengaturan::simpan($nilai);
        $this->reset('logoKiri', 'logoKanan');
        $this->dispatch('toast', pesan: 'Kop surat disimpan.');
    }

    /**
     * Kembalikan logo ke bawaan.
     */
    public function hapusLogo(string $posisi): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);

        $kunci = match ($posisi) {
            'kiri' => PembuatPdf::KOP_LOGO_KIRI,
            'kanan' => PembuatPdf::KOP_LOGO_KANAN,
            default => null,
        };
        if ($kunci === null) {
            return;
        }

        $this->hapusBerkas(Pengaturan::ambil($kunci));
        Pengaturan::simpan([$kunci => null]);
        $this->dispatch('toast', pesan: 'Logo dikembalikan ke bawaan.');
    }

    /**
     * Kembalikan teks kop ke bawaan (belum disimpan sampai tombol Simpan ditekan).
     */
    public function pakaiTeksBawaan(): void
    {
        $this->baris = array_values(PembuatPdf::KOP_BAWAAN);
    }

    /**
     * URL logo untuk pratinjau: unggahan baru, unggahan tersimpan, atau bawaan.
     */
    public function urlLogo(string $posisi): string
    {
        $baru = $posisi === 'kiri' ? $this->logoKiri : $this->logoKanan;
        if ($baru instanceof TemporaryUploadedFile && in_array(strtolower($baru->getClientOriginalExtension()), ['png', 'jpg', 'jpeg', 'webp'], true)) {
            return $baru->temporaryUrl();
        }

        $tersimpan = Pengaturan::urlBerkas($posisi === 'kiri' ? PembuatPdf::KOP_LOGO_KIRI : PembuatPdf::KOP_LOGO_KANAN);

        return $tersimpan ?? ($posisi === 'kiri' ? asset('images/Logo_Pemda_Kalbar.png') : Pengaturan::urlLogo());
    }

    private function isiBaris(): void
    {
        $this->baris = array_values(array_map(
            fn (string $kunci): string => Pengaturan::ambil($kunci) ?? PembuatPdf::KOP_BAWAAN[$kunci],
            array_keys(PembuatPdf::KOP_BAWAAN),
        ));
    }

    private function hapusBerkas(?string $jalur): void
    {
        if (filled($jalur) && str_starts_with($jalur, self::FOLDER_LOGO.'/')) {
            Storage::disk('public')->delete($jalur);
        }
    }
};
?>

@php
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-emerald-500 focus:outline-none';
    $kelasBerkas = 'mt-2 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-2 file:py-1.5 file:font-semibold file:text-emerald-700';
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Kop Surat</h1>
            <p class="mt-1 text-sm text-slate-500">Dipakai di semua dokumen cetak Administrasi.</p>
        </div>
        <button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan,logoKiri,logoKanan"
            class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50">
            <span wire:loading.remove wire:target="simpan">Simpan</span>
            <span wire:loading wire:target="simpan">Menyimpan...</span>
        </button>
    </div>

    <div class="overflow-x-auto rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
        <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-400">Pratinjau</p>
        <div class="flex min-w-[40rem] items-center gap-4 border-b-4 border-double border-black pb-2 font-[Arial] text-black">
            <img src="{{ $this->urlLogo('kiri') }}" alt="Logo kiri" class="h-20 w-20 object-contain">
            <div class="flex-1 text-center leading-tight">
                <div class="text-base">{{ $baris[0] ?? '' }}</div>
                <div class="text-2xl font-bold">{{ $baris[1] ?? '' }}</div>
                <div class="text-sm">{{ $baris[2] ?? '' }}</div>
                <div class="text-sm whitespace-pre">{{ $baris[3] ?? '' }}</div>
            </div>
            <img src="{{ $this->urlLogo('kanan') }}" alt="Logo kanan" class="h-20 w-20 object-contain">
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-4 rounded-2xl bg-white p-6 text-sm shadow-sm ring-1 ring-slate-200/70">
            @foreach (['Baris 1 (instansi)', 'Baris 2 (nama sekolah, tebal)', 'Baris 3 (alamat)', 'Baris 4 (laman, pos-el, NPSN)'] as $i => $label)
                <div wire:key="baris-{{ $i }}">
                    <label for="baris-{{ $i }}" class="font-semibold text-slate-800">{{ $label }}</label>
                    <input id="baris-{{ $i }}" type="text" wire:model.live.debounce.400ms="baris.{{ $i }}" maxlength="150" class="{{ $kelasInput }}">
                    @error('baris.'.$i) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endforeach
            <button type="button" wire:click="pakaiTeksBawaan" class="text-xs font-semibold text-emerald-700 hover:underline">Isi dengan teks bawaan</button>
        </div>

        <div class="space-y-4">
            @foreach (['kiri' => 'Logo kiri', 'kanan' => 'Logo kanan'] as $posisi => $label)
                @php $properti = $posisi === 'kiri' ? 'logoKiri' : 'logoKanan'; @endphp
                <div wire:key="logo-{{ $posisi }}" class="rounded-2xl bg-white p-5 text-sm shadow-sm ring-1 ring-slate-200/70">
                    <p class="font-semibold text-slate-800">{{ $label }}</p>
                    <div class="mt-2 flex items-center gap-3">
                        <img src="{{ $this->urlLogo($posisi) }}" alt="{{ $label }}" class="size-16 rounded-lg bg-slate-50 object-contain p-1 ring-1 ring-slate-200">
                        <p class="text-xs text-slate-500">PNG/JPG/WebP, maks. 1 MB, minimal 100 px. Latar transparan lebih rapi.</p>
                    </div>
                    <input type="file" wire:model="{{ $properti }}" accept="image/png,image/jpeg,image/webp" aria-label="{{ $label }}" class="{{ $kelasBerkas }}">
                    <span wire:loading wire:target="{{ $properti }}" class="text-xs text-slate-500">Mengunggah...</span>
                    @error($properti) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @if (filled(\App\Models\Pengaturan::ambil($posisi === 'kiri' ? PembuatPdf::KOP_LOGO_KIRI : PembuatPdf::KOP_LOGO_KANAN)))
                        <button type="button" wire:loading.attr="disabled" wire:target="hapusLogo('{{ $posisi }}')"
                            x-on:click="$dispatch('konfirmasi', {
                                judul: 'Kembalikan ke bawaan?',
                                pesan: @js(ucfirst(strtolower($label)).' unggahan dihapus dan kop kembali memakai logo bawaan.'),
                                tombol: 'Ya, kembalikan',
                                bahaya: true,
                                aksi: () => $wire.hapusLogo('{{ $posisi }}'),
                            })"
                            class="mt-2 text-xs font-semibold text-rose-700 hover:underline disabled:opacity-50">Kembalikan ke bawaan</button>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
