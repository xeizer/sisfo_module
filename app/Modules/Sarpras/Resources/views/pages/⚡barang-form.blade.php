<?php

use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Enums\SumberDana;
use App\Modules\Sarpras\Models\Barang;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Models\Lokasi;
use App\Modules\Sarpras\Services\PembacaRekapBos;
use App\Modules\Sarpras\Services\PembuatKodeInventaris;
use App\Modules\Sarpras\Services\PencatatBarang;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tambah atau ubah barang (satu baris pengadaan). Saat ditambah, unit dibuat otomatis beserta kode inventarisnya.
 */
new #[Layout('sarpras::layouts.app')] #[Title('Data Barang')] class extends Component
{
    #[Locked]
    public ?int $idBarang = null;

    public string $nomorBast = '';

    /** Tanggal BAST dengan format YYYY/MM/DD. */
    public string $tanggal = '';

    public string $penyedia = '';

    public string $sumberDana = 'bos_reguler';

    public string $kodeBarang = '';

    public string $namaBarang = '';

    public string $namaSpesifik = '';

    public string $spesifikasi = '';

    public string $merk = '';

    public string $warna = '';

    public string $bahan = '';

    public string $hargaSatuan = '';

    public string $jumlah = '1';

    public string $satuan = 'Unit';

    public string $jenis = 'modal';

    public string $pencatatan = 'per_unit';

    public string $keterangan = '';

    /** @var list<int|string> */
    public array $kategoriDipilih = [];

    public string $lokasiAwal = '';

    public string $kondisiAwal = 'baik';

    public function mount(?Barang $barang = null): void
    {
        $this->authorize(IzinSarpras::KelolaBarang->value);

        if ($barang === null || ! $barang->exists) {
            return;
        }

        $this->idBarang = $barang->id;
        $this->nomorBast = (string) $barang->nomor_bast;
        $this->tanggal = $barang->tanggal_perolehan->format('Y/m/d');
        $this->penyedia = (string) $barang->penyedia;
        $this->sumberDana = $barang->sumber_dana->value;
        $this->kodeBarang = (string) $barang->kode_barang;
        $this->namaBarang = $barang->nama_barang;
        $this->namaSpesifik = (string) $barang->nama_spesifik;
        $this->spesifikasi = (string) $barang->spesifikasi;
        $this->merk = (string) $barang->merk;
        $this->warna = (string) $barang->warna;
        $this->bahan = (string) $barang->bahan;
        $this->hargaSatuan = (string) $barang->harga_satuan;
        $this->jumlah = (string) $barang->jumlah;
        $this->satuan = $barang->satuan;
        $this->jenis = $barang->jenis->value;
        $this->pencatatan = $barang->pencatatan->value;
        $this->keterangan = (string) $barang->keterangan;
        $this->kategoriDipilih = $barang->kategori()->pluck('sarpras_kategori.id')->all();
    }

    public function updatedJenis(): void
    {
        if ($this->jenis === JenisBarang::HabisPakai->value) {
            $this->pencatatan = CaraPencatatan::Kolektif->value;
        }
    }

    public function simpan(PencatatBarang $pencatat, PembacaRekapBos $pembaca): void
    {
        $this->authorize(IzinSarpras::KelolaBarang->value);

        $this->hargaSatuan = preg_replace('/\D/', '', $this->hargaSatuan);
        $ubah = $this->idBarang !== null;

        $valid = $this->validate([
            'nomorBast' => ['nullable', 'string', 'max:100'],
            'tanggal' => ['required', 'date_format:Y/m/d'],
            'penyedia' => ['nullable', 'string', 'max:150'],
            'sumberDana' => ['required', Rule::enum(SumberDana::class)],
            'kodeBarang' => ['nullable', 'string', 'max:40', 'regex:/^[0-9.]+$/'],
            'namaBarang' => ['required', 'string', 'max:200'],
            'namaSpesifik' => ['nullable', 'string', 'max:200'],
            'spesifikasi' => ['nullable', 'string', 'max:2000'],
            'merk' => ['nullable', 'string', 'max:100'],
            'warna' => ['nullable', 'string', 'max:50'],
            'bahan' => ['nullable', 'string', 'max:50'],
            'hargaSatuan' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:10000'],
            'satuan' => ['required', 'string', 'max:30'],
            'jenis' => [Rule::requiredIf(! $ubah), Rule::enum(JenisBarang::class)],
            'pencatatan' => [Rule::requiredIf(! $ubah), Rule::enum(CaraPencatatan::class)],
            'keterangan' => ['nullable', 'string', 'max:300'],
            'kategoriDipilih' => ['array'],
            'kategoriDipilih.*' => ['integer', Rule::exists('sarpras_kategori', 'id')],
            'lokasiAwal' => ['nullable', Rule::exists('sarpras_lokasi', 'id')->where('aktif', true)],
            'kondisiAwal' => ['required', Rule::enum(KondisiBarang::class)],
        ], [
            'tanggal.date_format' => 'Tanggal BAST harus berformat YYYY/MM/DD, misalnya 2026/02/26.',
            'kodeBarang.regex' => 'Kode barang hanya boleh angka dan titik.',
        ], [
            'nomorBast' => 'nomor BAST', 'namaBarang' => 'nama barang', 'hargaSatuan' => 'harga satuan', 'sumberDana' => 'sumber dana',
        ]);

        $kunci = $pembaca->kunciDobel($valid['nomorBast'], $valid['kodeBarang'], $valid['namaSpesifik']);
        if ($kunci !== null) {
            $kembar = Barang::query()->where('nomor_bast', trim($valid['nomorBast']))->whereKeyNot($this->idBarang ?? 0)->get(['nomor_bast', 'kode_barang', 'nama_spesifik'])
                ->contains(fn (Barang $lain): bool => $pembaca->kunciDobel($lain->nomor_bast, $lain->kode_barang, $lain->nama_spesifik) === $kunci);
            if ($kembar) {
                $this->addError('nomorBast', 'Sudah ada barang dengan Nomor BAST, Kode Barang, dan Nama Spesifik yang sama.');

                return;
            }
        }

        $data = [
            'nomor_bast' => $valid['nomorBast'],
            'tanggal_perolehan' => str_replace('/', '-', $valid['tanggal']),
            'penyedia' => $valid['penyedia'],
            'sumber_dana' => $valid['sumberDana'],
            'kode_barang' => $valid['kodeBarang'],
            'nama_barang' => $valid['namaBarang'],
            'nama_spesifik' => $valid['namaSpesifik'],
            'spesifikasi' => $valid['spesifikasi'],
            'merk' => $valid['merk'],
            'warna' => $valid['warna'],
            'bahan' => $valid['bahan'],
            'harga_satuan' => $valid['hargaSatuan'],
            'jumlah' => $valid['jumlah'],
            'satuan' => $valid['satuan'],
            'jenis' => $valid['jenis'],
            'pencatatan' => $valid['pencatatan'],
            'keterangan' => $valid['keterangan'],
        ];
        $kategori = array_map('intval', $valid['kategoriDipilih']);

        if ($ubah) {
            $barang = $pencatat->perbarui(Barang::query()->findOrFail($this->idBarang), $data, $kategori);
            session()->flash('status', 'Barang diperbarui.');
        } else {
            $barang = $pencatat->simpanBaru($data, $kategori, filled($valid['lokasiAwal']) ? (int) $valid['lokasiAwal'] : null, KondisiBarang::from($valid['kondisiAwal']), auth()->user());
            $banyakUnit = $barang->unit()->count();
            session()->flash('status', "Barang disimpan dengan {$banyakUnit} kode inventaris.");
        }

        $this->redirectRoute('sarpras.barang.detail', $barang, navigate: true);
    }

    /**
     * @return Collection<int, Kategori>
     */
    #[Computed]
    public function pilihanKategori(): Collection
    {
        return Kategori::query()->where('aktif', true)->orWhereIn('id', $this->kategoriDipilih)->orderBy('urutan')->orderBy('nama')->get(['id', 'nama']);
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
     * Perkiraan kode pertama yang akan dibuat (nomor pasti ditentukan saat disimpan).
     */
    public function perkiraanKode(): ?string
    {
        if (preg_match('#^(\d{4})/\d{2}/\d{2}$#', $this->tanggal, $cocok) !== 1) {
            return null;
        }

        $terakhir = (int) DB::table('sarpras_penomoran')->where('kunci', 'inventaris:'.$cocok[1])->value('nomor_terakhir');

        return sprintf('%s-%s-%04d', app(PembuatKodeInventaris::class)->prefiks(), $cocok[1], $terakhir + 1);
    }
};
?>

@php
    $ubah = $idBarang !== null;
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $kelasKartu = 'rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70';
    $banyakKode = (int) $jumlah > 0 ? ($pencatatan === 'kolektif' ? 1 : (int) $jumlah) : 0;
    $totalHarga = (int) preg_replace('/\D/', '', $hargaSatuan) * max(0, (int) $jumlah);
@endphp
<form wire:submit="simpan" class="space-y-5">
    <div>
        <a href="{{ $ubah ? route('sarpras.barang.detail', $idBarang) : route('sarpras.beranda') }}" wire:navigate class="text-sm text-utama-700 hover:underline">‹ {{ $ubah ? 'Detail barang' : 'Daftar Barang' }}</a>
        <h1 class="mt-1 text-xl font-extrabold tracking-tight text-slate-900">{{ $ubah ? 'Ubah Barang' : 'Tambah Barang' }}</h1>
        <p class="mt-1 text-sm text-slate-500">Isi satu baris pengadaan seperti di rekap BOS. Kolom bertanda * wajib.</p>
    </div>

    <div class="{{ $kelasKartu }}">
        <h2 class="text-sm font-bold text-slate-900">Pengadaan</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label for="nomor-bast" class="text-sm font-medium text-slate-700">Nomor BAST</label>
                <input id="nomor-bast" type="text" wire:model="nomorBast" maxlength="100" class="{{ $kelasInput }}">
                @error('nomorBast') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="tanggal-bast" class="text-sm font-medium text-slate-700">Tanggal BAST *</label>
                <input id="tanggal-bast" type="text" wire:model.blur="tanggal" placeholder="2026/02/26" inputmode="numeric" maxlength="10" class="{{ $kelasInput }} font-mono">
                <p class="mt-1 text-xs text-slate-500">Format YYYY/MM/DD.</p>
                @error('tanggal') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="penyedia" class="text-sm font-medium text-slate-700">Nama penyedia</label>
                <input id="penyedia" type="text" wire:model="penyedia" maxlength="150" class="{{ $kelasInput }}">
                @error('penyedia') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="sumber-dana" class="text-sm font-medium text-slate-700">Sumber dana *</label>
                <select id="sumber-dana" wire:model="sumberDana" class="{{ $kelasInput }}">
                    @foreach (SumberDana::cases() as $pilihan)
                        <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                    @endforeach
                </select>
                @error('sumberDana') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>

    <div class="{{ $kelasKartu }}">
        <h2 class="text-sm font-bold text-slate-900">Barang</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label for="kode-barang" class="text-sm font-medium text-slate-700">Kode barang daerah</label>
                <input id="kode-barang" type="text" wire:model="kodeBarang" maxlength="40" placeholder="1.3.2.06.01.01.048" class="{{ $kelasInput }} font-mono">
                <p class="mt-1 text-xs text-slate-500">Opsional. Angka dan titik.</p>
                @error('kodeBarang') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="nama-barang" class="text-sm font-medium text-slate-700">Nama barang *</label>
                <input id="nama-barang" type="text" wire:model="namaBarang" maxlength="200" class="{{ $kelasInput }}">
                @error('namaBarang') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="nama-spesifik" class="text-sm font-medium text-slate-700">Nama spesifik</label>
                <input id="nama-spesifik" type="text" wire:model="namaSpesifik" maxlength="200" class="{{ $kelasInput }}">
                @error('namaSpesifik') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label for="spesifikasi" class="text-sm font-medium text-slate-700">Spesifikasi</label>
                <textarea id="spesifikasi" wire:model="spesifikasi" rows="2" maxlength="2000" class="{{ $kelasInput }}"></textarea>
                @error('spesifikasi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            @foreach (['merk' => ['Merk', 100], 'warna' => ['Warna', 50], 'bahan' => ['Bahan', 50]] as $properti => [$label, $maks])
                <div wire:key="isian-{{ $properti }}">
                    <label for="isian-{{ $properti }}" class="text-sm font-medium text-slate-700">{{ $label }}</label>
                    <input id="isian-{{ $properti }}" type="text" wire:model="{{ $properti }}" maxlength="{{ $maks }}" class="{{ $kelasInput }}">
                    @error($properti) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </div>

    <div class="{{ $kelasKartu }}">
        <h2 class="text-sm font-bold text-slate-900">Jumlah & harga</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div>
                <label for="harga-satuan" class="text-sm font-medium text-slate-700">Harga satuan (Rp) *</label>
                <input id="harga-satuan" type="text" inputmode="numeric" wire:model.live.debounce.500ms="hargaSatuan" placeholder="3500000" class="{{ $kelasInput }}">
                @error('hargaSatuan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="jumlah" class="text-sm font-medium text-slate-700">Jumlah *</label>
                <input id="jumlah" type="number" min="1" max="10000" wire:model.live.debounce.500ms="jumlah" class="{{ $kelasInput }}">
                @error('jumlah') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="satuan" class="text-sm font-medium text-slate-700">Satuan *</label>
                <input id="satuan" type="text" wire:model="satuan" maxlength="30" class="{{ $kelasInput }}">
                @error('satuan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="rounded-xl bg-slate-50 p-3 sm:col-span-3">
                <p class="text-xs text-slate-500">Total harga (otomatis)</p>
                <p class="text-lg font-extrabold text-slate-900">Rp {{ number_format($totalHarga, 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    <div class="{{ $kelasKartu }}">
        <h2 class="text-sm font-bold text-slate-900">Klasifikasi & pencatatan</h2>
        <div class="mt-4 grid gap-5 lg:grid-cols-2">
            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Jenis *</legend>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    @foreach (JenisBarang::cases() as $pilihan)
                        <label wire:key="jenis-{{ $pilihan->value }}" @class([
                            'rounded-xl p-3 text-sm',
                            'cursor-pointer' => ! $ubah,
                            'bg-utama-50 ring-2 ring-utama-500' => $jenis === $pilihan->value,
                            'ring-1 ring-slate-300' => $jenis !== $pilihan->value,
                            'opacity-60' => $ubah && $jenis !== $pilihan->value,
                        ])>
                            <input type="radio" wire:model.live="jenis" value="{{ $pilihan->value }}" @disabled($ubah) class="text-utama-600">
                            <b>{{ $pilihan->label() }}</b>
                            <span class="block text-xs text-slate-500">{{ $pilihan === JenisBarang::Modal ? 'Aset tetap, punya kondisi' : 'Stok, selalu kolektif' }}</span>
                        </label>
                    @endforeach
                </div>
                @error('jenis') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </fieldset>
            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Pencatatan *</legend>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    @foreach (CaraPencatatan::cases() as $pilihan)
                        @php $terkunci = $ubah || ($jenis === JenisBarang::HabisPakai->value && $pilihan === CaraPencatatan::PerUnit); @endphp
                        <label wire:key="pencatatan-{{ $pilihan->value }}" @class([
                            'rounded-xl p-3 text-sm',
                            'cursor-pointer' => ! $terkunci,
                            'bg-utama-50 ring-2 ring-utama-500' => $pencatatan === $pilihan->value,
                            'ring-1 ring-slate-300' => $pencatatan !== $pilihan->value,
                            'opacity-60' => $terkunci && $pencatatan !== $pilihan->value,
                        ])>
                            <input type="radio" wire:model.live="pencatatan" value="{{ $pilihan->value }}" @disabled($terkunci) class="text-utama-600">
                            <b>{{ $pilihan->label() }}</b>
                            <span class="block text-xs text-slate-500">{{ $pilihan === CaraPencatatan::PerUnit ? 'Tiap unit punya kode sendiri' : 'Satu kode untuk seluruh jumlah' }}</span>
                        </label>
                    @endforeach
                </div>
                @if ($ubah)
                    <p class="mt-1 text-xs text-slate-500">Jenis dan cara pencatatan tidak bisa diubah setelah disimpan.</p>
                @endif
                @error('pencatatan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="lg:col-span-2">
                <legend class="text-sm font-medium text-slate-700">Kategori <span class="font-normal text-slate-400">(boleh lebih dari satu)</span></legend>
                <div class="mt-2 flex flex-wrap gap-2">
                    @forelse ($this->pilihanKategori as $pilihan)
                        @php $dipilih = in_array($pilihan->id, array_map('intval', $kategoriDipilih), true); @endphp
                        <label wire:key="kategori-{{ $pilihan->id }}" @class([
                            'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1',
                            'bg-utama-50 text-utama-700 ring-utama-300' => $dipilih,
                            'text-slate-600 ring-slate-300 hover:bg-slate-50' => ! $dipilih,
                        ])>
                            <input type="checkbox" wire:model.live="kategoriDipilih" value="{{ $pilihan->id }}" class="size-3 rounded border-slate-300 text-utama-600">{{ $pilihan->nama }}
                        </label>
                    @empty
                        <p class="text-xs text-slate-400">Belum ada kategori. Tambahkan di Kategori & Lokasi.</p>
                    @endforelse
                </div>
                @error('kategoriDipilih.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </fieldset>

            @unless ($ubah)
                <div>
                    <label for="lokasi-awal" class="text-sm font-medium text-slate-700">Lokasi awal</label>
                    <select id="lokasi-awal" wire:model="lokasiAwal" class="{{ $kelasInput }}">
                        <option value="">— Belum ditempatkan —</option>
                        @foreach ($this->pilihanLokasi as $pilihan)
                            <option value="{{ $pilihan->id }}">{{ $pilihan->nama }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Semua unit ditaruh di lokasi ini; bisa dipindah per unit nanti.</p>
                    @error('lokasiAwal') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kondisi-awal" class="text-sm font-medium text-slate-700">Kondisi awal</label>
                    <select id="kondisi-awal" wire:model="kondisiAwal" class="{{ $kelasInput }}">
                        @foreach (KondisiBarang::cases() as $pilihan)
                            <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                        @endforeach
                    </select>
                    @error('kondisiAwal') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endunless

            <div class="lg:col-span-2">
                <label for="keterangan" class="text-sm font-medium text-slate-700">Keterangan</label>
                <input id="keterangan" type="text" wire:model="keterangan" maxlength="300" class="{{ $kelasInput }}">
                @error('keterangan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-amber-50 p-4 ring-1 ring-amber-200">
        <p class="text-sm text-amber-900">
            @if ($ubah)
                Menambah jumlah membuat unit baru (belum ditempatkan). Mengurangi jumlah hanya membuang unit yang belum ditempatkan, tanpa nomor seri, dan masih baik.
            @elseif ($banyakKode > 0 && ($perkiraan = $this->perkiraanKode()))
                Saat disimpan akan dibuat <b>{{ $banyakKode }} kode inventaris</b>, mulai sekitar <b class="font-mono">{{ $perkiraan }}</b> (tahun dari tanggal BAST).
            @else
                Isi tanggal BAST dan jumlah untuk melihat perkiraan kode inventaris.
            @endif
        </p>
        <div class="flex gap-2">
            <a href="{{ $ubah ? route('sarpras.barang.detail', $idBarang) : route('sarpras.beranda') }}" wire:navigate class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Batal</a>
            <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:opacity-50">
                <span wire:loading.remove wire:target="simpan">Simpan barang</span>
                <span wire:loading wire:target="simpan">Menyimpan…</span>
            </button>
        </div>
    </div>
</form>
