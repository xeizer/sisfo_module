<?php

use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\SumberDana;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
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
 * Daftar Barang Sarpras: satu baris per pengadaan, dengan ringkasan unit, penempatan, dan nilai perolehan.
 */
new #[Layout('sarpras::layouts.app')] #[Title('Daftar Barang')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $jenis = '';

    #[Url(except: '')]
    public string $kategori = '';

    /** Id lokasi, atau "kosong" untuk unit yang belum ditempatkan. */
    #[Url(except: '')]
    public string $lokasi = '';

    #[Url(except: '')]
    public string $sumber = '';

    #[Url(except: '')]
    public string $tahun = '';

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'jenis', 'kategori', 'lokasi', 'sumber', 'tahun'], true)) {
            $this->resetPage();
        }
    }

    public function bersihkanFilter(): void
    {
        $this->reset('cari', 'jenis', 'kategori', 'lokasi', 'sumber', 'tahun');
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Barang>
     */
    #[Computed]
    public function daftarBarang(): LengthAwarePaginator
    {
        return $this->kueri()
            ->with('kategori:id,nama,kelompok_jurusan')
            ->withSum(['unit as unit_aktif' => fn (Builder $q) => $q->yangAktif()], 'jumlah')
            ->withSum(['unit as unit_ditempatkan' => fn (Builder $q) => $q->yangAktif()->whereNotNull('lokasi_id')], 'jumlah')
            ->withSum(['unit as unit_rusak' => fn (Builder $q) => $q->yangAktif()->where('kondisi', '!=', KondisiBarang::Baik->value)], 'jumlah')
            ->withMin('unit as kode_awal', 'kode_inventaris')
            ->withMax('unit as kode_akhir', 'kode_inventaris')
            ->orderByDesc('tanggal_perolehan')
            ->orderByDesc('id')
            ->paginate(25);
    }

    /**
     * Ringkasan seluruh inventaris (tidak terpengaruh filter).
     *
     * @return array{pengadaan: int, unit: int, nilai: int, belumDitempatkan: int, rusak: int}
     */
    #[Computed]
    public function ringkasan(): array
    {
        return [
            'pengadaan' => Barang::query()->count(),
            'unit' => (int) Unit::query()->yangAktif()->sum('jumlah'),
            'nilai' => (int) Barang::query()->get(['harga_satuan', 'jumlah'])->sum(fn (Barang $barang): int => $barang->total_harga),
            'belumDitempatkan' => (int) Unit::query()->yangAktif()->whereNull('lokasi_id')->sum('jumlah'),
            'rusak' => (int) Unit::query()->yangAktif()->where('kondisi', '!=', KondisiBarang::Baik->value)->sum('jumlah'),
        ];
    }

    /**
     * @return Collection<int, Kategori>
     */
    #[Computed]
    public function pilihanKategori(): Collection
    {
        return Kategori::query()->orderBy('urutan')->orderBy('nama')->get(['id', 'nama']);
    }

    /**
     * @return Collection<int, Lokasi>
     */
    #[Computed]
    public function pilihanLokasi(): Collection
    {
        return Lokasi::query()->orderBy('nama')->get(['id', 'nama']);
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function pilihanTahun(): array
    {
        return Barang::query()->orderByDesc('tanggal_perolehan')->pluck('tanggal_perolehan')
            ->map(fn ($tanggal): int => (int) $tanggal->format('Y'))->unique()->values()->all();
    }

    /**
     * @return Builder<Barang>
     */
    private function kueri(): Builder
    {
        $kueri = Barang::query();

        if (($cari = trim($this->cari)) !== '') {
            $kueri->where(function (Builder $q) use ($cari): void {
                foreach (['nama_barang', 'nama_spesifik', 'merk', 'nomor_bast', 'kode_barang', 'penyedia'] as $kolom) {
                    $q->orWhereLike($kolom, "%{$cari}%", caseSensitive: false);
                }
                $q->orWhereHas('unit', fn (Builder $u) => $u->whereLike('kode_inventaris', "%{$cari}%", caseSensitive: false)->orWhereLike('nomor_seri', "%{$cari}%", caseSensitive: false));
            });
        }

        if (JenisBarang::tryFrom($this->jenis) !== null) {
            $kueri->where('jenis', $this->jenis);
        }

        if (ctype_digit($this->kategori)) {
            $kueri->whereHas('kategori', fn (Builder $q) => $q->whereKey((int) $this->kategori));
        }

        if ($this->lokasi === 'kosong') {
            $kueri->whereHas('unit', fn (Builder $q) => $q->yangAktif()->whereNull('lokasi_id'));
        } elseif (ctype_digit($this->lokasi)) {
            $kueri->whereHas('unit', fn (Builder $q) => $q->where('lokasi_id', (int) $this->lokasi));
        }

        if (SumberDana::tryFrom($this->sumber) !== null) {
            $kueri->where('sumber_dana', $this->sumber);
        }

        if (preg_match('/^\d{4}$/', $this->tahun) === 1) {
            $kueri->whereBetween('tanggal_perolehan', [$this->tahun.'-01-01', $this->tahun.'-12-31']);
        }

        return $kueri;
    }
};
?>

@php
    $rupiah = fn (int $nilai): string => 'Rp '.number_format($nilai, 0, ',', '.');
    $angka = fn (int $nilai): string => number_format($nilai, 0, ',', '.');
    $kelasPilih = 'rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $adaFilter = $cari !== '' || $jenis !== '' || $kategori !== '' || $lokasi !== '' || $sumber !== '' || $tahun !== '';
    $ringkasan = $this->ringkasan;
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Daftar Barang</h1>
            <p class="mt-1 text-sm text-slate-500">Satu baris = satu pengadaan. Barang "per unit" otomatis mendapat kode inventaris tiap unit.</p>
        </div>
        <div class="flex gap-2">
            @can(IzinSarpras::Impor->value)
                <a href="{{ route('sarpras.impor') }}" wire:navigate class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 hover:bg-slate-50">Impor Excel</a>
            @endcan
            @can(IzinSarpras::KelolaBarang->value)
                <a href="{{ route('sarpras.barang.tambah') }}" wire:navigate class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700">+ Tambah barang</a>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ([
            ['Total unit', $angka($ringkasan['unit']), $angka($ringkasan['pengadaan']).' pengadaan', 'text-slate-900'],
            ['Nilai perolehan', $rupiah($ringkasan['nilai']), 'harga × jumlah', 'text-slate-900'],
            ['Belum ditempatkan', $angka($ringkasan['belumDitempatkan']), 'unit tanpa lokasi', 'text-amber-700'],
            ['Rusak', $angka($ringkasan['rusak']), 'rusak ringan + berat', 'text-rose-700'],
        ] as [$label, $nilai, $keterangan, $warna])
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70">
                <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase">{{ $label }}</p>
                <p class="mt-1 text-2xl font-extrabold {{ $warna }}">{{ $nilai }}</p>
                <p class="text-xs text-slate-500">{{ $keterangan }}</p>
            </div>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <label for="cari-barang" class="sr-only">Cari barang</label>
            <input id="cari-barang" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama, merk, kode SMK7, BAST, no. seri…" class="{{ $kelasPilih }} w-full sm:w-72">
            <select wire:model.live="jenis" aria-label="Jenis" class="{{ $kelasPilih }}">
                <option value="">Semua jenis</option>
                @foreach (JenisBarang::cases() as $pilihan)
                    <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                @endforeach
            </select>
            <select wire:model.live="kategori" aria-label="Kategori" class="{{ $kelasPilih }}">
                <option value="">Semua kategori</option>
                @foreach ($this->pilihanKategori as $pilihan)
                    <option value="{{ $pilihan->id }}">{{ $pilihan->nama }}</option>
                @endforeach
            </select>
            <select wire:model.live="lokasi" aria-label="Lokasi" class="{{ $kelasPilih }}">
                <option value="">Semua lokasi</option>
                <option value="kosong">Belum ditempatkan</option>
                @foreach ($this->pilihanLokasi as $pilihan)
                    <option value="{{ $pilihan->id }}">{{ $pilihan->nama }}</option>
                @endforeach
            </select>
            <select wire:model.live="sumber" aria-label="Sumber dana" class="{{ $kelasPilih }}">
                <option value="">Semua sumber dana</option>
                @foreach (SumberDana::cases() as $pilihan)
                    <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                @endforeach
            </select>
            <select wire:model.live="tahun" aria-label="Tahun perolehan" class="{{ $kelasPilih }}">
                <option value="">Semua tahun</option>
                @foreach ($this->pilihanTahun as $pilihan)
                    <option value="{{ $pilihan }}">{{ $pilihan }}</option>
                @endforeach
            </select>
            @if ($adaFilter)
                <button type="button" wire:click="bersihkanFilter" class="text-sm font-semibold text-utama-700 hover:underline">Bersihkan filter</button>
            @endif
            <span wire:loading wire:target="cari, jenis, kategori, lokasi, sumber, tahun, bersihkanFilter" class="text-xs text-slate-400">Memuat…</span>
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="cari, jenis, kategori, lokasi, sumber, tahun, bersihkanFilter, gotoPage, nextPage, previousPage">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wider text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5">Barang</th>
                        <th class="px-4 py-2.5">Kategori</th>
                        <th class="px-4 py-2.5">Perolehan</th>
                        <th class="px-4 py-2.5">Jumlah & penempatan</th>
                        <th class="px-4 py-2.5 text-right">Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($this->daftarBarang as $barang)
                        @php
                            $aktif = (int) $barang->unit_aktif;
                            $ditempatkan = (int) $barang->unit_ditempatkan;
                            $persen = $aktif > 0 ? (int) round($ditempatkan / $aktif * 100) : 0;
                        @endphp
                        <tr wire:key="barang-{{ $barang->id }}" class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('sarpras.barang.detail', $barang) }}" wire:navigate class="font-semibold text-slate-900 hover:text-utama-700">
                                    {{ $barang->nama_tampil }}@if ($barang->merk) <span class="font-normal text-slate-500">· {{ $barang->merk }}</span>@endif
                                </a>
                                @if ($barang->spesifikasi)
                                    <p class="max-w-md truncate text-xs text-slate-500" title="{{ $barang->spesifikasi }}">{{ $barang->spesifikasi }}</p>
                                @endif
                                @if ($barang->kode_awal)
                                    <p class="mt-0.5 font-mono text-[11px] text-slate-400">{{ $barang->kode_awal }}@if ($barang->kode_akhir !== $barang->kode_awal) – {{ \Illuminate\Support\Str::afterLast($barang->kode_akhir, '-') }}@endif</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($barang->kategori as $satuKategori)
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">{{ $satuKategori->nama }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs whitespace-nowrap text-slate-600">
                                {{ $barang->tanggal_perolehan->format('Y/m/d') }}<br><span class="text-slate-400">{{ $barang->sumber_dana->label() }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold whitespace-nowrap text-slate-900">
                                    {{ $angka($aktif) }} {{ $barang->satuan }}
                                    @if ((int) $barang->unit_rusak > 0)
                                        <span class="ml-1 rounded bg-rose-50 px-1.5 text-[11px] font-semibold text-rose-700">{{ $barang->unit_rusak }} rusak</span>
                                    @endif
                                </p>
                                <div class="mt-1 h-1.5 w-28 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-emerald-500" style="width: {{ $persen }}%"></div></div>
                                <p class="mt-0.5 text-[11px] {{ $ditempatkan === $aktif ? 'text-emerald-700' : 'text-amber-700' }}">
                                    {{ $ditempatkan === $aktif ? 'semua ditempatkan' : ($aktif - $ditempatkan).' belum ditempatkan' }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap text-slate-700">
                                {{ $rupiah($barang->total_harga) }}<br><span class="text-[11px] text-slate-400">@ {{ $rupiah($barang->harga_satuan) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-sm text-slate-400">
                                {{ $adaFilter ? 'Tidak ada barang yang cocok dengan filter.' : 'Belum ada barang. Tambahkan barang atau impor dari Excel.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->daftarBarang->hasPages())
            <div class="border-t border-slate-100 px-4 py-3">{{ $this->daftarBarang->links() }}</div>
        @endif
    </div>
</div>
