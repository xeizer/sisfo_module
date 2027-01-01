<?php

use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\StatusUnit;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Models\Unit;
use App\Modules\Sarpras\Services\PencatatBarang;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Detail barang: data pengadaan dan daftar unit. Unit bisa dipindahkan, diubah kondisinya, atau ditandai dihapuskan
 * secara massal; nomor seri dan keterangan diubah per unit.
 */
new #[Layout('sarpras::layouts.app')] #[Title('Detail Barang')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $idBarang;

    #[Url(except: '')]
    public string $filterLokasi = '';

    #[Url(except: '')]
    public string $filterKondisi = '';

    #[Url(except: '')]
    public string $filterStatus = 'aktif';

    /** @var list<int|string> */
    public array $dipilih = [];

    /** Tujuan aksi massal: "" = tetap, "kosong" = belum ditempatkan, atau id lokasi. */
    public string $massalLokasi = '';

    public string $massalKondisi = '';

    public string $massalStatus = '';

    #[Locked]
    public ?int $idUnitUbah = null;

    public string $nomorSeri = '';

    public string $keteranganUnit = '';

    public function mount(Barang $barang): void
    {
        $this->idBarang = $barang->id;
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['filterLokasi', 'filterKondisi', 'filterStatus'], true)) {
            $this->resetPage();
            $this->dipilih = [];
        }
    }

    /**
     * Terapkan lokasi/kondisi/status ke unit terpilih milik barang ini.
     */
    public function terapkanMassal(): void
    {
        $this->authorize(IzinSarpras::KelolaBarang->value);

        $this->validate([
            'dipilih' => ['required', 'array', 'min:1', 'max:500'],
            'dipilih.*' => ['integer'],
            'massalLokasi' => ['nullable', Rule::in(['', 'kosong', ...Lokasi::query()->where('aktif', true)->pluck('id')->map(fn (int $id): string => (string) $id)->all()])],
            'massalKondisi' => ['nullable', Rule::in(['', ...array_column(KondisiBarang::cases(), 'value')])],
            'massalStatus' => ['nullable', Rule::in(['', ...array_column(StatusUnit::cases(), 'value')])],
        ], ['dipilih.required' => 'Pilih minimal satu unit.', 'massalLokasi.in' => 'Lokasi tidak tersedia.']);

        $perubahan = [];
        if ($this->massalLokasi !== '') {
            $perubahan['lokasi_id'] = $this->massalLokasi === 'kosong' ? null : (int) $this->massalLokasi;
        }
        if ($this->massalKondisi !== '') {
            $perubahan['kondisi'] = $this->massalKondisi;
        }
        if ($this->massalStatus !== '') {
            $perubahan['status'] = $this->massalStatus;
        }

        if ($perubahan === []) {
            $this->addError('massalLokasi', 'Pilih lokasi, kondisi, atau status yang akan diterapkan.');

            return;
        }

        $jumlah = Unit::query()->where('barang_id', $this->idBarang)->whereKey(array_map('intval', $this->dipilih))->update($perubahan);

        $this->reset('dipilih', 'massalLokasi', 'massalKondisi', 'massalStatus');
        unset($this->daftarUnit, $this->ringkasan);
        $this->dispatch('toast', pesan: "{$jumlah} unit diperbarui.");
    }

    public function bukaUbahUnit(int $idUnit): void
    {
        $this->authorize(IzinSarpras::KelolaBarang->value);

        $unit = Unit::query()->where('barang_id', $this->idBarang)->findOrFail($idUnit);
        $this->resetValidation();
        $this->idUnitUbah = $unit->id;
        $this->nomorSeri = (string) $unit->nomor_seri;
        $this->keteranganUnit = (string) $unit->keterangan;
    }

    public function tutupUbahUnit(): void
    {
        $this->idUnitUbah = null;
    }

    public function simpanUnit(): void
    {
        $this->authorize(IzinSarpras::KelolaBarang->value);

        $valid = $this->validate([
            'nomorSeri' => ['nullable', 'string', 'max:100'],
            'keteranganUnit' => ['nullable', 'string', 'max:300'],
        ], [], ['nomorSeri' => 'nomor seri', 'keteranganUnit' => 'keterangan']);

        $unit = Unit::query()->where('barang_id', $this->idBarang)->findOrFail($this->idUnitUbah);
        $unit->update([
            'nomor_seri' => filled($valid['nomorSeri']) ? trim($valid['nomorSeri']) : null,
            'keterangan' => filled($valid['keteranganUnit']) ? trim($valid['keteranganUnit']) : null,
        ]);

        $this->idUnitUbah = null;
        unset($this->daftarUnit);
        $this->dispatch('toast', pesan: "Unit {$unit->kode_inventaris} diperbarui.");
    }

    public function hapusBarang(PencatatBarang $pencatat): void
    {
        $this->authorize(IzinSarpras::KelolaBarang->value);

        $barang = $this->barang;
        $pencatat->hapus($barang);

        session()->flash('status', "Barang \"{$barang->nama_tampil}\" dihapus.");
        $this->redirectRoute('sarpras.beranda', navigate: true);
    }

    #[Computed]
    public function barang(): Barang
    {
        return Barang::query()->with(['kategori:id,nama', 'pembuat:id,name'])->findOrFail($this->idBarang);
    }

    /**
     * @return LengthAwarePaginator<int, Unit>
     */
    #[Computed]
    public function daftarUnit(): LengthAwarePaginator
    {
        $kueri = Unit::query()->where('barang_id', $this->idBarang)->with('lokasi:id,nama');

        if ($this->filterLokasi === 'kosong') {
            $kueri->whereNull('lokasi_id');
        } elseif (ctype_digit($this->filterLokasi)) {
            $kueri->where('lokasi_id', (int) $this->filterLokasi);
        }
        if (KondisiBarang::tryFrom($this->filterKondisi) !== null) {
            $kueri->where('kondisi', $this->filterKondisi);
        }
        if (StatusUnit::tryFrom($this->filterStatus) !== null) {
            $kueri->where('status', $this->filterStatus);
        }

        return $kueri->orderBy('id')->paginate(50);
    }

    /**
     * @return array{aktif: int, ditempatkan: int, rusak: int, dihapuskan: int, semuaBersih: bool}
     */
    #[Computed]
    public function ringkasan(): array
    {
        $unit = Unit::query()->where('barang_id', $this->idBarang)->get();
        $aktif = $unit->where('status', StatusUnit::Aktif);

        return [
            'aktif' => (int) $aktif->sum('jumlah'),
            'ditempatkan' => (int) $aktif->whereNotNull('lokasi_id')->sum('jumlah'),
            'rusak' => (int) $aktif->where('kondisi', '!=', KondisiBarang::Baik)->sum('jumlah'),
            'dihapuskan' => (int) $unit->where('status', StatusUnit::Dihapuskan)->sum('jumlah'),
            'semuaBersih' => $unit->every(fn (Unit $satu): bool => $satu->bersih()),
        ];
    }

    /**
     * @return Collection<int, Lokasi>
     */
    #[Computed]
    public function pilihanLokasi(): Collection
    {
        return Lokasi::query()->where('aktif', true)->orderBy('nama')->get(['id', 'nama']);
    }

    /**
     * Pilih/lepas semua unit di halaman ini.
     */
    public function pilihSemuaDiHalaman(): void
    {
        $idHalaman = $this->daftarUnit->pluck('id')->map(fn (int $id): string => (string) $id)->all();
        $sudahSemua = array_diff($idHalaman, array_map('strval', $this->dipilih)) === [];
        $this->dipilih = $sudahSemua ? [] : $idHalaman;
    }
};
?>

@php
    $barang = $this->barang;
    $ringkasan = $this->ringkasan;
    $bolehKelola = auth()->user()->can(IzinSarpras::KelolaBarang->value);
    $rupiah = fn (int $nilai): string => 'Rp '.number_format($nilai, 0, ',', '.');
    $kelasPilih = 'rounded-lg border-0 bg-white px-3 py-1.5 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $info = [
        ['Nomor BAST', $barang->nomor_bast ?? '—'],
        ['Tanggal BAST', $barang->tanggal_perolehan->format('Y/m/d')],
        ['Penyedia', $barang->penyedia ?? '—'],
        ['Sumber dana', $barang->sumber_dana->label()],
        ['Kode barang daerah', $barang->kode_barang ?? '—'],
        ['Nama barang', $barang->nama_barang],
        ['Spesifikasi', $barang->spesifikasi ?? '—'],
        ['Warna / bahan', ($barang->warna ?? '—').' / '.($barang->bahan ?? '—')],
        ['Harga satuan × jumlah', $rupiah($barang->harga_satuan).' × '.$barang->jumlah.' '.$barang->satuan],
        ['Total', $rupiah($barang->total_harga)],
        ['Keterangan', $barang->keterangan ?? '—'],
        ['Dicatat oleh', $barang->pembuat?->name ?? '—'],
    ];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('sarpras.beranda') }}" wire:navigate class="text-sm text-utama-700 hover:underline">‹ Daftar Barang</a>
            <h1 class="mt-1 text-xl font-extrabold tracking-tight text-slate-900">
                {{ $barang->nama_tampil }}@if ($barang->merk) · {{ $barang->merk }}@endif
            </h1>
            <div class="mt-1 flex flex-wrap gap-1">
                <span class="rounded-full bg-utama-100 px-2 py-0.5 text-[11px] font-semibold text-utama-700">{{ $barang->jenis->label() }}</span>
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">{{ $barang->pencatatan->label() }}</span>
                @foreach ($barang->kategori as $satuKategori)
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">{{ $satuKategori->nama }}</span>
                @endforeach
            </div>
        </div>
        @if ($bolehKelola)
            <div class="flex gap-2">
                @if ($ringkasan['semuaBersih'])
                    <button type="button" wire:loading.attr="disabled" wire:target="hapusBarang"
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Hapus barang?',
                            pesan: @js('"'.$barang->nama_tampil.'" beserta '.$ringkasan['aktif'].' unitnya akan dihapus. Gunakan hanya untuk salah input; barang yang tidak dipakai lagi cukup ditandai Dihapuskan.'),
                            tombol: 'Ya, hapus',
                            bahaya: true,
                            aksi: () => $wire.hapusBarang(),
                        })"
                        class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-rose-700 shadow-sm ring-1 ring-rose-200 hover:bg-rose-50 disabled:opacity-50">Hapus barang</button>
                @endif
                <a href="{{ route('sarpras.barang.ubah', $barang) }}" wire:navigate class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 hover:bg-slate-50">Ubah data pengadaan</a>
            </div>
        @endif
    </div>
    @error('barang') <p class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700 ring-1 ring-rose-200">{{ $message }}</p> @enderror

    <div class="grid gap-5 xl:grid-cols-[20rem_1fr]">
        <div class="h-fit rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <h2 class="text-sm font-bold text-slate-900">Data pengadaan</h2>
            <dl class="mt-3 grid grid-cols-2 gap-3 xl:grid-cols-1">
                @foreach ($info as [$label, $nilai])
                    <div>
                        <dt class="text-xs text-slate-500">{{ $label }}</dt>
                        <dd class="text-sm font-medium break-words text-slate-900">{{ $nilai }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Unit ({{ number_format($ringkasan['aktif'], 0, ',', '.') }} {{ $barang->satuan }} aktif)</h2>
                    <p class="text-xs text-slate-500">
                        {{ $ringkasan['ditempatkan'] }} ditempatkan · {{ $ringkasan['aktif'] - $ringkasan['ditempatkan'] }} belum · {{ $ringkasan['rusak'] }} rusak
                        @if ($ringkasan['dihapuskan'] > 0) · {{ $ringkasan['dihapuskan'] }} dihapuskan @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <select wire:model.live="filterLokasi" aria-label="Filter lokasi" class="{{ $kelasPilih }}">
                        <option value="">Semua lokasi</option>
                        <option value="kosong">Belum ditempatkan</option>
                        @foreach ($this->pilihanLokasi as $pilihan)
                            <option value="{{ $pilihan->id }}">{{ $pilihan->nama }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="filterKondisi" aria-label="Filter kondisi" class="{{ $kelasPilih }}">
                        <option value="">Semua kondisi</option>
                        @foreach (KondisiBarang::cases() as $pilihan)
                            <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="filterStatus" aria-label="Filter status" class="{{ $kelasPilih }}">
                        <option value="">Semua status</option>
                        @foreach (StatusUnit::cases() as $pilihan)
                            <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($bolehKelola)
                <div class="flex flex-wrap items-center gap-2 border-b border-utama-100 bg-utama-50 px-4 py-2.5 text-sm">
                    <b class="text-utama-800">{{ count($dipilih) }} unit dipilih</b>
                    <span class="text-slate-400">|</span>
                    <select wire:model="massalLokasi" aria-label="Pindahkan ke lokasi" class="{{ $kelasPilih }}">
                        <option value="">Lokasi: tetap</option>
                        <option value="kosong">→ Belum ditempatkan</option>
                        @foreach ($this->pilihanLokasi as $pilihan)
                            <option value="{{ $pilihan->id }}">→ {{ $pilihan->nama }}</option>
                        @endforeach
                    </select>
                    <select wire:model="massalKondisi" aria-label="Ubah kondisi" class="{{ $kelasPilih }}">
                        <option value="">Kondisi: tetap</option>
                        @foreach (KondisiBarang::cases() as $pilihan)
                            <option value="{{ $pilihan->value }}">→ {{ $pilihan->label() }}</option>
                        @endforeach
                    </select>
                    <select wire:model="massalStatus" aria-label="Ubah status" class="{{ $kelasPilih }}">
                        <option value="">Status: tetap</option>
                        @foreach (StatusUnit::cases() as $pilihan)
                            <option value="{{ $pilihan->value }}">→ {{ $pilihan->label() }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:loading.attr="disabled" wire:target="terapkanMassal" @disabled(count($dipilih) === 0)
                        x-on:click="$wire.massalStatus === 'dihapuskan'
                            ? $dispatch('konfirmasi', {
                                judul: 'Tandai ' + $wire.dipilih.length + ' unit dihapuskan?',
                                pesan: 'Unit yang dipilih ditandai Dihapuskan dan tidak dihitung sebagai aset aktif. Datanya tetap tersimpan dan bisa diaktifkan lagi.',
                                tombol: 'Ya, tandai dihapuskan',
                                bahaya: true,
                                aksi: () => $wire.terapkanMassal(),
                            })
                            : $wire.terapkanMassal()"
                        class="rounded-lg bg-utama-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="terapkanMassal">Terapkan</span>
                        <span wire:loading wire:target="terapkanMassal">Menerapkan…</span>
                    </button>
                    @if (count($dipilih) > 0)
                        <button type="button" wire:click="$set('dipilih', [])" class="ml-auto text-xs text-slate-500 hover:underline">Batal pilih</button>
                    @endif
                    @error('dipilih') <p class="w-full text-xs text-rose-600">{{ $message }}</p> @enderror
                    @error('massalLokasi') <p class="w-full text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="filterLokasi, filterKondisi, filterStatus, gotoPage, nextPage, previousPage">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wider text-slate-500 uppercase">
                        <tr>
                            @if ($bolehKelola)
                                <th class="w-10 px-4 py-2.5">
                                    <button type="button" wire:click="pilihSemuaDiHalaman" class="text-[11px] font-semibold text-utama-700 normal-case hover:underline">Semua</button>
                                </th>
                            @endif
                            <th class="px-4 py-2.5">Kode inventaris</th>
                            <th class="px-4 py-2.5">No. reg</th>
                            @if ($barang->pencatatan->value === 'kolektif')
                                <th class="px-4 py-2.5">Jumlah</th>
                            @endif
                            <th class="px-4 py-2.5">Lokasi</th>
                            <th class="px-4 py-2.5">Kondisi</th>
                            <th class="px-4 py-2.5">No. seri / keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($this->daftarUnit as $unit)
                            <tr wire:key="unit-{{ $unit->id }}" @class(['bg-utama-50/60' => in_array((string) $unit->id, array_map('strval', $dipilih), true), 'opacity-60' => $unit->status === StatusUnit::Dihapuskan])>
                                @if ($bolehKelola)
                                    <td class="px-4 py-2.5"><input type="checkbox" wire:model.live="dipilih" value="{{ $unit->id }}" aria-label="Pilih {{ $unit->kode_inventaris }}" class="rounded border-slate-300 text-utama-600"></td>
                                @endif
                                <td class="px-4 py-2.5 font-mono text-xs font-semibold whitespace-nowrap text-slate-900">
                                    {{ $unit->kode_inventaris }}
                                    @if ($unit->status === StatusUnit::Dihapuskan)
                                        <span class="ml-1 rounded bg-slate-200 px-1.5 font-sans text-[10px] font-semibold text-slate-700">Dihapuskan</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $unit->nomor_register ? sprintf('%04d', $unit->nomor_register) : '—' }}</td>
                                @if ($barang->pencatatan->value === 'kolektif')
                                    <td class="px-4 py-2.5">{{ $unit->jumlah }} {{ $barang->satuan }}</td>
                                @endif
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    @if ($unit->lokasi)
                                        {{ $unit->lokasi->nama }}
                                    @else
                                        <span class="text-amber-700">Belum ditempatkan</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap {{ $unit->kondisi->warna() }}">{{ $unit->kondisi->label() }}</span></td>
                                <td class="px-4 py-2.5 text-xs text-slate-500">
                                    <span>{{ $unit->nomor_seri ?? '—' }}</span>
                                    @if ($unit->keterangan) <span class="block text-slate-400">{{ $unit->keterangan }}</span> @endif
                                    @if ($bolehKelola)
                                        <button type="button" wire:click="bukaUbahUnit({{ $unit->id }})" class="ml-1 font-semibold text-utama-700 hover:underline">Ubah</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-slate-400">Tidak ada unit yang cocok dengan filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($this->daftarUnit->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $this->daftarUnit->links(data: ['scrollTo' => false]) }}</div>
            @endif
            <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">Kode inventaris dibuat sistem dan tidak bisa diubah. Unit yang tidak dipakai lagi ditandai <b>Dihapuskan</b> (datanya tetap disimpan); nomornya tidak dipakai ulang.</p>
        </div>
    </div>

    @if ($idUnitUbah !== null)
        <div class="fixed inset-0 z-40 grid place-items-center bg-slate-900/40 p-4" wire:keydown.escape.window="tutupUbahUnit">
            <form wire:submit="simpanUnit" class="w-full max-w-md space-y-4 rounded-2xl bg-white p-6 text-sm shadow-xl ring-1 ring-slate-200">
                <p class="text-base font-bold text-slate-900">Ubah unit</p>
                <div>
                    <label for="nomor-seri" class="font-semibold text-slate-800">Nomor seri</label>
                    <input id="nomor-seri" type="text" wire:model="nomorSeri" maxlength="100" class="{{ $kelasInput }}" autofocus>
                    @error('nomorSeri') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="keterangan-unit" class="font-semibold text-slate-800">Keterangan</label>
                    <input id="keterangan-unit" type="text" wire:model="keteranganUnit" maxlength="300" class="{{ $kelasInput }}">
                    @error('keteranganUnit') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="tutupUbahUnit" class="rounded-lg px-4 py-2 font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpanUnit" class="rounded-lg bg-utama-600 px-4 py-2 font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="simpanUnit">Simpan</span>
                        <span wire:loading wire:target="simpanUnit">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
