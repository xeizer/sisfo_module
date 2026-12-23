<?php

use App\Modules\Administrasi\Enums\DokumenCetak;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Services\PembuatPdf;
use Illuminate\Support\Facades\Log;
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

    public function cetak(string $dokumen, PembuatPdf $pembuat): ?StreamedResponse
    {
        $this->authorize(IzinAdministrasi::Cetak->value);

        $jenis = DokumenCetak::tryFrom($dokumen);
        if ($jenis === null) {
            $this->dispatch('toast', pesan: 'Dokumen tidak dikenal.', jenis: 'gagal');

            return null;
        }

        try {
            $isi = $pembuat->buat($jenis, $this->pakaiScan);
        } catch (Throwable $galat) {
            Log::warning('Gagal membuat PDF Administrasi.', ['dokumen' => $jenis->value, 'galat' => $galat::class, 'pesan' => mb_substr($galat->getMessage(), 0, 300)]);
            $this->dispatch('toast', pesan: 'PDF gagal dibuat. Periksa koneksi internet lalu coba lagi beberapa saat.', jenis: 'gagal');

            return null;
        }

        $this->dispatch('toast', pesan: $jenis->judul().' siap diunduh.');

        return response()->streamDownload(function () use ($isi): void {
            echo $isi;
        }, $jenis->namaBerkas(), ['Content-Type' => 'application/pdf']);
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

    <div class="grid gap-4 md:grid-cols-2">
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
