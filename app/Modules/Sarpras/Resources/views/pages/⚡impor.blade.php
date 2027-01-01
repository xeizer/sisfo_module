<?php

use App\Models\Pengaturan;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Sarpras\Enums\CaraPencatatan;
use App\Modules\Sarpras\Enums\IzinSarpras;
use App\Modules\Sarpras\Enums\JenisBarang;
use App\Modules\Sarpras\Enums\KondisiBarang;
use App\Modules\Sarpras\Exports\TemplatImpor;
use App\Modules\Sarpras\Models\Kategori;
use App\Modules\Sarpras\Services\PembacaRekapBos;
use App\Modules\Sarpras\Services\PembuatKodeInventaris;
use App\Modules\Sarpras\Services\PencatatBarang;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor barang dari Excel (format Rekap Belanja Modal BOS): unggah → pratinjau → impor.
 * Hasil baca disimpan di session (bukan di properti publik) agar tidak bisa diubah dari browser;
 * berkas unggahan langsung dihapus setelah dibaca.
 */
new #[Layout('sarpras::layouts.app')] #[Title('Impor Excel')] class extends Component
{
    use WithFileUploads;

    public $berkas = null;

    #[Locked]
    public ?string $tokenPratinjau = null;

    #[Locked]
    public ?string $namaBerkas = null;

    /** @var array<int|string, string> nomor baris Excel => "asli" | "tukar" */
    public array $pilihanTanggal = [];

    public string $jenisBawaan = 'modal';

    public string $pencatatanBawaan = 'per_unit';

    public string $kategoriTambahan = '';

    public function mount(): void
    {
        $this->authorize(IzinSarpras::Impor->value);
    }

    public function unduhTemplat(): BinaryFileResponse
    {
        $this->authorize(IzinSarpras::Impor->value);

        return Excel::download(
            new TemplatImpor(Sekolah::query()->value('npsn'), Pengaturan::ambil(PembuatKodeInventaris::KUNCI_KODE_LOKASI)),
            'templat-impor-sarpras.xlsx',
        );
    }

    /**
     * Berkas langsung dibaca begitu selesai diunggah, sehingga pratinjau muncul tanpa klik tambahan.
     */
    public function updatedBerkas(): void
    {
        $this->baca(app(PembacaRekapBos::class));
    }

    public function baca(PembacaRekapBos $pembaca): void
    {
        $this->authorize(IzinSarpras::Impor->value);

        $this->validate([
            'berkas' => ['required', 'file', 'max:5120', 'extensions:xlsx'],
        ], ['berkas.extensions' => 'Berkas harus berformat .xlsx.', 'berkas.max' => 'Ukuran berkas maksimal 5 MB.'], ['berkas' => 'berkas']);

        try {
            $baris = $pembaca->baca($this->berkas);
        } catch (RuntimeException $e) {
            $this->addError('berkas', $e->getMessage());
            $this->hapusBerkasUnggahan();

            return;
        }

        $this->lupakanPratinjau();
        $this->namaBerkas = Str::limit($this->berkas->getClientOriginalName(), 80);
        $this->tokenPratinjau = Str::random(32);
        session()->put($this->kunciSession(), $baris);
        $this->pilihanTanggal = [];
        $this->hapusBerkasUnggahan();
        unset($this->pratinjau);

        if ($baris === []) {
            $this->dispatch('toast', pesan: 'Tidak ada baris barang di berkas ini.', jenis: 'peringatan');
        }
    }

    /**
     * Pilih tafsiran yang sama untuk semua tanggal ambigu.
     */
    public function pilihSemuaTanggal(string $pilihan): void
    {
        if (! in_array($pilihan, ['asli', 'tukar'], true)) {
            return;
        }

        foreach ($this->pratinjau as $baris) {
            if ($baris['pilihanTanggal'] !== null) {
                $this->pilihanTanggal[$baris['baris']] = $pilihan;
            }
        }
    }

    public function impor(PencatatBarang $pencatat, PembacaRekapBos $pembaca): void
    {
        $this->authorize(IzinSarpras::Impor->value);

        $this->validate([
            'jenisBawaan' => ['required', Rule::enum(JenisBarang::class)],
            'pencatatanBawaan' => ['required', Rule::enum(CaraPencatatan::class)],
            'kategoriTambahan' => ['nullable', Rule::exists('sarpras_kategori', 'id')],
            'pilihanTanggal.*' => ['in:asli,tukar'],
        ]);

        $baris = $pembaca->tandaiSudahAda($this->pratinjau);
        $siap = array_values(array_filter($baris, fn (array $satu): bool => $this->statusBaris($satu) === 'siap'));
        $belumDipilih = array_filter($baris, fn (array $satu): bool => $this->statusBaris($satu) === 'periksa');

        if ($belumDipilih !== []) {
            $this->addError('pilihanTanggal', 'Masih ada '.count($belumDipilih).' tanggal ambigu yang belum dipilih.');

            return;
        }
        if ($siap === []) {
            $this->addError('pilihanTanggal', 'Tidak ada baris yang siap diimpor.');

            return;
        }

        $unit = 0;

        DB::transaction(function () use ($siap, $pencatat, &$unit): void {
            foreach ($siap as $satu) {
                $tanggal = $satu['tanggal'] ?? $satu['pilihanTanggal'][$this->pilihanTanggal[$satu['baris']]];
                $kategori = $satu['kategori_id'];
                if (filled($this->kategoriTambahan)) {
                    $kategori[] = (int) $this->kategoriTambahan;
                }

                $barang = $pencatat->simpanBaru([
                    ...$satu['data'],
                    'tanggal_perolehan' => $tanggal,
                    'jenis' => $satu['jenis'] ?? $this->jenisBawaan,
                    'pencatatan' => $satu['pencatatan'] ?? $this->pencatatanBawaan,
                ], array_values(array_unique($kategori)), $satu['lokasi_id'], KondisiBarang::Baik, auth()->user());

                $unit += $barang->jumlah;
            }
        });

        $this->lupakanPratinjau();
        session()->flash('status', count($siap)." barang ({$unit} unit) berhasil diimpor.");
        $this->redirectRoute('sarpras.beranda', navigate: true);
    }

    public function batal(): void
    {
        $this->lupakanPratinjau();
        $this->reset('pilihanTanggal', 'namaBerkas');
        unset($this->pratinjau);
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function pratinjau(): array
    {
        return $this->tokenPratinjau ? session()->get($this->kunciSession(), []) : [];
    }

    /**
     * @return Collection<int, Kategori>
     */
    #[Computed]
    public function pilihanKategori(): Collection
    {
        return Kategori::query()->where('aktif', true)->orderBy('urutan')->orderBy('nama')->get(['id', 'nama']);
    }

    /**
     * Status baris: galat, dobel (sudah pernah diimpor / kembar di berkas), periksa (tanggal ambigu belum dipilih), siap.
     *
     * @param  array<string, mixed>  $baris
     */
    public function statusBaris(array $baris): string
    {
        return match (true) {
            $baris['galat'] !== [] => 'galat',
            $baris['dobel'] => 'dobel',
            $baris['pilihanTanggal'] !== null && ! in_array($this->pilihanTanggal[$baris['baris']] ?? null, ['asli', 'tukar'], true) => 'periksa',
            default => 'siap',
        };
    }

    private function kunciSession(): string
    {
        return 'sarpras.impor.'.$this->tokenPratinjau;
    }

    private function lupakanPratinjau(): void
    {
        if ($this->tokenPratinjau !== null) {
            session()->forget($this->kunciSession());
        }
        $this->tokenPratinjau = null;
    }

    private function hapusBerkasUnggahan(): void
    {
        if ($this->berkas !== null && method_exists($this->berkas, 'delete')) {
            $this->berkas->delete();
        }
        $this->reset('berkas');
    }
};
?>

@php
    $pratinjau = $this->pratinjau;
    $status = collect($pratinjau)->map(fn (array $baris): string => $this->statusBaris($baris));
    $jumlahStatus = $status->countBy();
    $siap = collect($pratinjau)->filter(fn (array $baris): bool => $this->statusBaris($baris) === 'siap');
    $ambigu = collect($pratinjau)->filter(fn (array $baris): bool => $baris['pilihanTanggal'] !== null && $baris['galat'] === [] && ! $baris['dobel'])->count();
    $rupiah = fn (int $nilai): string => 'Rp '.number_format($nilai, 0, ',', '.');
    $kelasPilih = 'rounded-lg border-0 bg-white px-3 py-1.5 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $lencana = [
        'siap' => ['Siap', 'bg-emerald-100 text-emerald-700'],
        'periksa' => ['Periksa tanggal', 'bg-amber-100 text-amber-800'],
        'dobel' => ['Sudah ada', 'bg-slate-200 text-slate-700'],
        'galat' => ['Galat', 'bg-rose-100 text-rose-700'],
    ];
    $formatTanggal = fn (string $tanggal): string => str_replace('-', '/', $tanggal);
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Impor Excel</h1>
        <p class="mt-1 text-sm text-slate-500">Memakai format <b>Rekap Belanja Modal (BOS)</b>. Baris judul kolom dicari otomatis; baris total dan tanda tangan diabaikan.</p>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-xs font-bold tracking-wider text-slate-400 uppercase">Langkah 1</p>
            <h2 class="mt-1 font-bold text-slate-900">Unduh templat</h2>
            <p class="mt-1 text-sm text-slate-500">Kolom sama dengan rekap BOS, ditambah kolom opsional <b>Lokasi</b>, <b>Kategori</b> (pisah koma), <b>Jenis</b> (Modal/Habis Pakai), dan <b>Pencatatan</b> (Per unit/Kolektif). Tulis tanggal sebagai <b>YYYY/MM/DD</b>.</p>
            <button type="button" wire:click="unduhTemplat" wire:loading.attr="disabled" wire:target="unduhTemplat" class="mt-3 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 hover:bg-slate-50 disabled:opacity-50">
                <span wire:loading.remove wire:target="unduhTemplat">Unduh templat .xlsx</span>
                <span wire:loading wire:target="unduhTemplat">Menyiapkan…</span>
            </button>
        </div>

        <form wire:submit="baca" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-2">
            <p class="text-xs font-bold tracking-wider text-slate-400 uppercase">Langkah 2</p>
            <h2 class="mt-1 font-bold text-slate-900">Unggah berkas</h2>
            <div class="mt-3" x-data="{ unggah: false, persen: 0, gagal: false }"
                x-on:livewire-upload-start="unggah = true; gagal = false; persen = 0"
                x-on:livewire-upload-progress="persen = $event.detail.progress"
                x-on:livewire-upload-finish="unggah = false; $refs.masukan.value = ''"
                x-on:livewire-upload-error="unggah = false; gagal = true; $refs.masukan.value = ''"
                x-on:livewire-upload-cancel="unggah = false; $refs.masukan.value = ''">
                <div class="flex flex-wrap items-center gap-3">
                    <label for="berkas-impor" class="sr-only">Berkas Excel</label>
                    <input id="berkas-impor" x-ref="masukan" type="file" wire:model="berkas" x-bind:disabled="unggah" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-utama-600 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-utama-700 disabled:opacity-50">
                    @if ($berkas !== null)
                        <button type="submit" wire:loading.attr="disabled" wire:target="berkas, baca"
                            class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:opacity-50">
                            <span wire:loading.remove wire:target="baca">Baca ulang</span>
                            <span wire:loading wire:target="baca">Membaca…</span>
                        </button>
                    @endif
                </div>
                <p class="mt-2 text-sm font-medium text-utama-700" wire:loading wire:target="berkas" role="status">
                    <span x-text="unggah ? 'Mengunggah… ' + persen + '%' : 'Membaca berkas…'">Memproses…</span>
                </p>
                <p class="mt-2 text-sm text-rose-600" x-show="gagal" x-cloak role="alert">Unggahan gagal. Periksa koneksi, lalu pilih berkas lagi.</p>
                @error('berkas') <p class="mt-2 text-sm text-rose-600" role="alert">{{ $message }}</p> @enderror
                @if ($namaBerkas !== null)
                    <p class="mt-2 text-sm text-emerald-700" wire:loading.remove wire:target="berkas">✓ <b>{{ $namaBerkas }}</b> sudah dibaca, lihat pratinjau di bawah. Pilih berkas lain untuk mengganti.</p>
                @else
                    <p class="mt-2 text-sm text-slate-500" wire:loading.remove wire:target="berkas" x-show="! gagal">Pilih berkas .xlsx; pratinjau muncul otomatis setelah terunggah.</p>
                @endif
            </div>
            <p class="mt-2 text-xs text-slate-500">Hanya .xlsx, maks. 5 MB, maks. {{ \App\Modules\Sarpras\Services\PembacaRekapBos::BATAS_BARIS }} barang. Berkas dihapus dari server setelah dibaca.</p>
        </form>
    </div>

    @if ($tokenPratinjau !== null)
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                <div>
                    <p class="text-xs font-bold tracking-wider text-slate-400 uppercase">Langkah 3 · Pratinjau {{ $namaBerkas }}</p>
                    <h2 class="font-bold text-slate-900">
                        {{ count($pratinjau) }} baris terbaca · {{ $siap->sum(fn ($b) => $b['data']['jumlah']) }} unit siap · {{ $rupiah($siap->sum(fn ($b) => $b['data']['harga_satuan'] * $b['data']['jumlah'])) }}
                    </h2>
                </div>
                <div class="flex flex-wrap gap-2 text-xs">
                    @foreach ($lencana as $kunci => [$label, $warna])
                        <span class="rounded-full px-2 py-0.5 font-semibold {{ $warna }}">{{ $jumlahStatus[$kunci] ?? 0 }} {{ strtolower($label) }}</span>
                    @endforeach
                </div>
            </div>

            @if ($ambigu > 0)
                <div class="flex flex-wrap items-center gap-3 border-b border-amber-100 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="flex-1"><b>{{ $ambigu }} tanggal ambigu:</b> sel tanggal Excel asli dengan hari dan bulan sama-sama ≤ 12, misalnya tampil "11/3/2026" tetapi tersimpan sebagai 3 November 2026. Pilih tafsiran yang benar per baris.</p>
                    <button type="button" wire:click="pilihSemuaTanggal('tukar')" class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-amber-300 hover:bg-amber-100">Semua: hari/bulan ditukar</button>
                    <button type="button" wire:click="pilihSemuaTanggal('asli')" class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-amber-300 hover:bg-amber-100">Semua: apa adanya</button>
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wider text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2.5">Baris</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5">Barang</th>
                            <th class="px-3 py-2.5">Tanggal BAST</th>
                            <th class="px-3 py-2.5 text-right">Jml</th>
                            <th class="px-3 py-2.5 text-right">Total</th>
                            <th class="px-3 py-2.5">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($pratinjau as $baris)
                            @php $statusBaris = $this->statusBaris($baris); @endphp
                            <tr wire:key="baris-{{ $baris['baris'] }}" @class(['bg-rose-50/40' => $statusBaris === 'galat', 'opacity-60' => $statusBaris === 'dobel'])>
                                <td class="px-3 py-2 text-xs text-slate-400">{{ $baris['baris'] }}</td>
                                <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap {{ $lencana[$statusBaris][1] }}">{{ $lencana[$statusBaris][0] }}</span></td>
                                <td class="px-3 py-2">
                                    <b class="text-slate-900">{{ $baris['data']['nama_spesifik'] ?? $baris['data']['nama_barang'] }}</b>
                                    @if ($baris['data']['merk']) <span class="text-slate-500">· {{ $baris['data']['merk'] }}</span> @endif
                                    @if ($baris['jenis'] ?? null)
                                        <span class="ml-1 rounded-full bg-slate-100 px-1.5 text-[10px] font-semibold text-slate-600">{{ JenisBarang::from($baris['jenis'])->label() }}</span>
                                    @endif
                                    <p class="font-mono text-[11px] text-slate-400">{{ $baris['data']['kode_barang'] ?? '—' }} · {{ $baris['data']['nomor_bast'] ?? 'tanpa BAST' }}</p>
                                </td>
                                <td class="px-3 py-2">
                                    @if ($baris['pilihanTanggal'] !== null)
                                        <div class="rounded-lg bg-amber-50 p-2 ring-1 ring-amber-200">
                                            <p class="text-[11px] font-semibold text-amber-800">Tanggal ambigu</p>
                                            <label class="mt-1 flex items-center gap-1 text-xs whitespace-nowrap">
                                                <input type="radio" wire:model.live="pilihanTanggal.{{ $baris['baris'] }}" value="tukar">
                                                <span class="font-mono">{{ $formatTanggal($baris['pilihanTanggal']['tukar']) }}</span> <span class="text-slate-400">(ditukar)</span>
                                            </label>
                                            <label class="flex items-center gap-1 text-xs whitespace-nowrap">
                                                <input type="radio" wire:model.live="pilihanTanggal.{{ $baris['baris'] }}" value="asli">
                                                <span class="font-mono">{{ $formatTanggal($baris['pilihanTanggal']['asli']) }}</span> <span class="text-slate-400">(apa adanya)</span>
                                            </label>
                                        </div>
                                    @else
                                        <span class="font-mono text-xs">{{ $baris['tanggal'] ? $formatTanggal($baris['tanggal']) : '—' }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-right">{{ $baris['data']['jumlah'] }}</td>
                                <td class="px-3 py-2 text-right whitespace-nowrap">{{ $rupiah($baris['data']['harga_satuan'] * $baris['data']['jumlah']) }}</td>
                                <td class="px-3 py-2 text-xs">
                                    @if ($baris['dobel'])
                                        <p class="text-slate-600">Sudah pernah diimpor atau kembar di berkas (BAST + kode barang + nama spesifik sama). Dilewati.</p>
                                    @endif
                                    @foreach ($baris['galat'] as $galat)
                                        <p class="text-rose-700">{{ $galat }}</p>
                                    @endforeach
                                    @foreach ($baris['peringatan'] as $peringatan)
                                        <p class="text-amber-700">{{ $peringatan }}</p>
                                    @endforeach
                                    @if ($baris['lokasi_id'])
                                        <p class="text-slate-500">Lokasi: {{ $baris['lokasi'] }}</p>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-slate-400">Tidak ada baris barang di berkas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 p-4">
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2">Jenis bila kolom kosong:
                        <select wire:model="jenisBawaan" class="{{ $kelasPilih }}">
                            @foreach (JenisBarang::cases() as $pilihan)
                                <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex items-center gap-2">Pencatatan bawaan:
                        <select wire:model="pencatatanBawaan" class="{{ $kelasPilih }}">
                            @foreach (CaraPencatatan::cases() as $pilihan)
                                <option value="{{ $pilihan->value }}">{{ $pilihan->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex items-center gap-2">Kategori tambahan:
                        <select wire:model="kategoriTambahan" class="{{ $kelasPilih }}">
                            <option value="">—</option>
                            @foreach ($this->pilihanKategori as $pilihan)
                                <option value="{{ $pilihan->id }}">{{ $pilihan->nama }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="batal" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Batal</button>
                    <button type="button" wire:loading.attr="disabled" wire:target="impor" @disabled($siap->isEmpty() || ($jumlahStatus['periksa'] ?? 0) > 0)
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Impor dari Excel?',
                            pesan: @js('Barang dari '.$namaBerkas.' akan disimpan. Tiap unit mendapat kode inventaris baru; nomor yang sudah terpakai tidak bisa dipakai ulang.'),
                            tombol: 'Ya, impor',
                            rincian: @js([
                                ['Barang', number_format($siap->count(), 0, ',', '.')],
                                ['Unit', number_format($siap->sum(fn ($b) => $b['data']['jumlah']), 0, ',', '.')],
                                ['Nilai', $rupiah($siap->sum(fn ($b) => $b['data']['harga_satuan'] * $b['data']['jumlah']))],
                            ]),
                            aksi: () => $wire.impor(),
                        })"
                        class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="impor">Impor {{ $siap->count() }} barang</span>
                        <span wire:loading wire:target="impor">Mengimpor…</span>
                    </button>
                </div>
            </div>
            @error('pilihanTanggal') <p class="border-t border-slate-100 px-4 py-3 text-sm text-rose-600">{{ $message }}</p> @enderror
            <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">Kunci anti-dobel: <b>Nomor BAST + Kode Barang + Nama Spesifik</b>. Barang "Habis Pakai" selalu kolektif. Total Harga di Excel tidak dipakai; sistem menghitung harga × jumlah.</p>
        </div>
    @endif
</div>
