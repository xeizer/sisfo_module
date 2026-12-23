<?php

use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Enums\KelompokPegawai;
use App\Modules\Administrasi\Services\HariEfektif;
use App\Modules\Administrasi\Services\PembuatPdf;
use App\Modules\Administrasi\Services\SusunanGuru;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dokumen Cetak: formulir kosong dengan kop dan pejabat penanda tangan, diunduh sebagai PDF.
 */
new #[Layout('administrasi::layouts.app')] #[Title('Dokumen Cetak')] class extends Component
{
    /** Pakai scan tanda tangan (bila sudah diunggah); bawaan tanda tangan basah. */
    public bool $pakaiScan = false;

    /** Bulan Daftar Hadir Guru (Y-m). */
    public string $bulan = '';

    /** @var list<string> kelompok pegawai yang dicetak di Daftar Hadir Guru */
    public array $kelompok = [];

    public function mount(): void
    {
        $this->bulan = CarbonImmutable::now(config('sisfo.zona_waktu'))->format('Y-m');
        $this->kelompok = array_map(fn (KelompokPegawai $k): string => $k->value, KelompokPegawai::cases());
    }

    /**
     * Ringkasan hari efektif bulan terpilih, atau null bila bulan tidak sah.
     *
     * @return array{jumlah: int, libur: array<string, string>}|null
     */
    #[Computed]
    public function ringkasanBulan(): ?array
    {
        $bulan = $this->bulanTerpilih();
        if ($bulan === null) {
            return null;
        }

        $hariEfektif = app(HariEfektif::class);

        return ['jumlah' => count($hariEfektif->dalamBulan($bulan)), 'libur' => $hariEfektif->tanggalLibur($bulan)];
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function jumlahPegawai(): array
    {
        return app(SusunanGuru::class)->jumlahPerKelompok();
    }

    public function cetak(string $dokumen, PembuatPdf $pembuat): ?StreamedResponse
    {
        $this->authorize(IzinAdministrasi::Cetak->value);

        $jenis = DokumenCetak::tryFrom($dokumen);
        if ($jenis === null) {
            $this->dispatch('toast', pesan: 'Dokumen tidak dikenal.', jenis: 'gagal');

            return null;
        }

        $opsi = [];
        $namaBerkas = $jenis->namaBerkas();
        if ($jenis === DokumenCetak::DaftarHadirGuru) {
            $this->validate([
                'bulan' => ['required', 'date_format:Y-m'],
                'kelompok' => ['required', 'array', 'min:1'],
                'kelompok.*' => [Rule::enum(KelompokPegawai::class)],
            ], ['kelompok.required' => 'Pilih minimal satu kelompok.', 'kelompok.min' => 'Pilih minimal satu kelompok.'], ['bulan' => 'bulan']);

            $opsi = [
                'bulan' => $this->bulanTerpilih(),
                'kelompok' => array_values(array_filter(KelompokPegawai::cases(), fn (KelompokPegawai $k): bool => in_array($k->value, $this->kelompok, true))),
            ];
            $namaBerkas = $jenis->value.'-'.$this->bulan.'.pdf';
        }

        try {
            $isi = $pembuat->buat($jenis, $this->pakaiScan, $opsi);
        } catch (Throwable $galat) {
            Log::warning('Gagal membuat PDF Administrasi.', ['dokumen' => $jenis->value, 'galat' => $galat::class, 'pesan' => mb_substr($galat->getMessage(), 0, 300)]);
            $this->dispatch('toast', pesan: 'PDF gagal dibuat. Periksa koneksi internet lalu coba lagi beberapa saat.', jenis: 'gagal');

            return null;
        }

        $this->dispatch('toast', pesan: $jenis->judul().' siap diunduh.');

        return response()->streamDownload(function () use ($isi): void {
            echo $isi;
        }, $namaBerkas, ['Content-Type' => 'application/pdf']);
    }

    private function bulanTerpilih(): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->bulan) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $this->bulan, config('sisfo.zona_waktu'));
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Dokumen Cetak</h1>
            <p class="mt-1 text-sm text-slate-500">Formulir kosong siap fotokopi. Sistem hanya mengisi kop surat dan pejabat penanda tangan.</p>
        </div>
        <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-white px-4 py-2.5 text-sm shadow-sm ring-1 ring-slate-200/70">
            <input type="checkbox" wire:model.live="pakaiScan" class="peer sr-only">
            <span class="relative h-5 w-9 rounded-full bg-slate-300 transition peer-checked:bg-emerald-600 after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-4"></span>
            <span class="font-semibold text-slate-700">Pakai tanda tangan scan</span>
        </label>
    </div>

    @cannot(IzinAdministrasi::Cetak->value)
        <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">Anda belum punya izin mencetak dokumen. Hubungi admin.</p>
    @endcannot

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach (DokumenCetak::cases() as $dokumen)
            <div wire:key="dokumen-{{ $dokumen->value }}" class="flex flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                <div class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-700">
                        <x-sisfo.ikon nama="document-text" class="size-5" />
                    </span>
                    <div>
                        <h2 class="font-bold text-slate-900">{{ $dokumen->judul() }}</h2>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $dokumen->keterangan() }}</p>
                    </div>
                </div>
                @if ($dokumen === DokumenCetak::DaftarHadirGuru)
                    <div class="mt-4 space-y-3 text-sm">
                        <div>
                            <label for="bulan-daftar-hadir" class="font-semibold text-slate-800">Bulan</label>
                            <input id="bulan-daftar-hadir" type="month" wire:model.live="bulan"
                                class="mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                            @error('bulan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            @if ($ringkasan = $this->ringkasanBulan)
                                <p class="mt-1 text-xs text-emerald-700">
                                    {{ $ringkasan['jumlah'] }} hari efektif
                                    @if ($ringkasan['libur'] !== [])
                                        · libur: {{ collect(array_keys($ringkasan['libur']))->map(fn (string $t): string => \Carbon\CarbonImmutable::parse($t)->format('j'))->implode(', ') }}
                                    @endif
                                </p>
                            @endif
                        </div>
                        <fieldset>
                            <legend class="font-semibold text-slate-800">Kelompok</legend>
                            @foreach (KelompokPegawai::cases() as $satuKelompok)
                                <label wire:key="kelompok-{{ $satuKelompok->value }}" class="mt-1 flex items-center gap-2">
                                    <input type="checkbox" wire:model="kelompok" value="{{ $satuKelompok->value }}" class="rounded text-emerald-600">
                                    {{ $satuKelompok->label() }}
                                    <span class="text-xs text-slate-400">· {{ $this->jumlahPegawai[$satuKelompok->value] ?? 0 }} orang</span>
                                </label>
                            @endforeach
                            @error('kelompok') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </fieldset>
                    </div>
                @endif
                @can(IzinAdministrasi::Cetak->value)
                    <button type="button" wire:click="cetak('{{ $dokumen->value }}')" wire:loading.attr="disabled" wire:target="cetak"
                        class="mt-5 inline-flex items-center justify-center gap-2 self-start rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50">
                        <x-sisfo.ikon nama="printer" class="size-4" />
                        <span wire:loading.remove wire:target="cetak('{{ $dokumen->value }}')">Cetak PDF</span>
                        <span wire:loading wire:target="cetak('{{ $dokumen->value }}')">Membuat PDF…</span>
                    </button>
                @endcan
            </div>
        @endforeach
    </div>

    <p class="text-xs text-slate-500">PDF dibuat lewat layanan Cloudflare dan membutuhkan internet. Bila sedang ramai, pembuatan bisa memakan waktu hingga ±15 detik.</p>
</div>
