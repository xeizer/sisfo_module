<?php

use App\Modules\Administrasi\Enums\GolonganJabatan;
use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Models\PenandaTangan;
use App\Modules\Master\Models\Gtk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Pejabat sekolah: tiap jabatan dihubungkan ke GTK aktif (nama, gelar, NIP dari Master),
 * dengan golongan jabatan (urutan daftar hadir) dan scan tanda tangan + stempel opsional di disk privat.
 */
new #[Layout('administrasi::layouts.app')] #[Title('Pejabat Sekolah')] class extends Component
{
    use WithFileUploads;

    /** Jabatan yang dipakai formulir; tidak bisa dihapus. */
    private const array JABATAN_TETAP = ['kepala-sekolah', 'waka-kurikulum', 'koordinator-piket'];

    private const string FOLDER_SCAN = 'administrasi/ttd';

    /** @var array<int, string|null> id penanda tangan => ptk_id */
    public array $pilihan = [];

    /** @var array<int, TemporaryUploadedFile|null> id penanda tangan => scan baru */
    public array $scan = [];

    /** @var array<int, string> id penanda tangan => golongan */
    public array $golongan = [];

    public string $jabatanBaru = '';

    public string $golonganBaru = 'kajur';

    public function mount(): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $this->pilihan = $this->daftar->pluck('ptk_id', 'id')->all();
        $this->golongan = $this->daftar->mapWithKeys(fn (PenandaTangan $p): array => [$p->id => $p->golongan->value])->all();
    }

    /**
     * @return Collection<int, PenandaTangan>
     */
    #[Computed]
    public function daftar(): Collection
    {
        return PenandaTangan::query()->with('gtk')->orderBy('urutan')->orderBy('id')->get()
            ->sortBy(fn (PenandaTangan $p): array => [$p->golongan->peringkat() ?? 9, $p->urutan, $p->id])
            ->values();
    }

    /**
     * @return Collection<int, Gtk>
     */
    #[Computed]
    public function gtk(): Collection
    {
        return Gtk::query()->yangAktif()->orderBy('nama')->get(['ptk_id', 'nama', 'gelar_depan', 'gelar_belakang', 'nip']);
    }

    public function simpanPejabat(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $penanda = PenandaTangan::query()->findOrFail($id);

        $this->validate([
            'pilihan.'.$id => ['nullable', 'string', Rule::exists('master_gtk', 'ptk_id')->where('aktif', true)],
        ], attributes: ['pilihan.'.$id => 'pejabat']);

        $penanda->update(['ptk_id' => $this->pilihan[$id] ?: null]);
        unset($this->daftar);
        $this->dispatch('toast', pesan: 'Pejabat '.$penanda->jabatan.' disimpan.');
    }

    public function simpanGolongan(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $penanda = PenandaTangan::query()->findOrFail($id);

        if ($this->jabatanTetap($penanda)) {
            $this->golongan[$id] = $penanda->golongan->value;

            return;
        }

        $this->validate(['golongan.'.$id => ['required', Rule::enum(GolonganJabatan::class)]], attributes: ['golongan.'.$id => 'golongan']);

        $penanda->update(['golongan' => $this->golongan[$id]]);
        unset($this->daftar);
        $this->dispatch('toast', pesan: 'Golongan '.$penanda->jabatan.' disimpan.');
    }

    public function simpanScan(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $penanda = PenandaTangan::query()->findOrFail($id);

        $this->validate([
            'scan.'.$id => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:min_width=100,min_height=50'],
        ], attributes: ['scan.'.$id => 'scan tanda tangan']);

        $lama = $penanda->ttd_scan;
        $penanda->update(['ttd_scan' => $this->scan[$id]->store(self::FOLDER_SCAN, PenandaTangan::DISK_SCAN)]);
        $this->hapusBerkas($lama);

        unset($this->scan[$id], $this->daftar);
        $this->dispatch('toast', pesan: 'Scan tanda tangan '.$penanda->jabatan.' disimpan.');
    }

    public function hapusScan(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $penanda = PenandaTangan::query()->findOrFail($id);

        $this->hapusBerkas($penanda->ttd_scan);
        $penanda->update(['ttd_scan' => null]);
        unset($this->daftar);
        $this->dispatch('toast', pesan: 'Scan tanda tangan dihapus.');
    }

    public function tambahJabatan(): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $this->jabatanBaru = trim($this->jabatanBaru);

        $this->validate([
            'jabatanBaru' => ['required', 'string', 'max:100', function (string $atribut, string $nilai, Closure $gagal): void {
                if (PenandaTangan::query()->where('kode', Str::slug($nilai))->exists()) {
                    $gagal('Jabatan ini sudah ada.');
                }
            }],
            'golonganBaru' => ['required', Rule::enum(GolonganJabatan::class)],
        ], attributes: ['jabatanBaru' => 'jabatan', 'golonganBaru' => 'golongan']);

        $penanda = PenandaTangan::query()->create([
            'kode' => Str::slug($this->jabatanBaru),
            'jabatan' => $this->jabatanBaru,
            'golongan' => $this->golonganBaru,
            'urutan' => (int) PenandaTangan::query()->max('urutan') + 1,
        ]);

        $this->pilihan[$penanda->id] = null;
        $this->golongan[$penanda->id] = $penanda->golongan->value;
        $this->reset('jabatanBaru');
        unset($this->daftar);
        $this->dispatch('toast', pesan: 'Jabatan '.$penanda->jabatan.' ditambahkan.');
    }

    public function hapusJabatan(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaPengaturan->value);
        $penanda = PenandaTangan::query()->findOrFail($id);

        if (in_array($penanda->kode, self::JABATAN_TETAP, true)) {
            $this->dispatch('toast', pesan: 'Jabatan ini dipakai formulir dan tidak bisa dihapus.', jenis: 'gagal');

            return;
        }

        $this->hapusBerkas($penanda->ttd_scan);
        $penanda->delete();
        unset($this->pilihan[$id], $this->daftar);
        $this->dispatch('toast', pesan: 'Jabatan '.$penanda->jabatan.' dihapus.');
    }

    /**
     * Pratinjau scan tersimpan sebagai data URI (berkas di disk privat, tidak punya URL publik).
     */
    public function pratinjauScan(PenandaTangan $penanda): ?string
    {
        $disk = Storage::disk(PenandaTangan::DISK_SCAN);
        if (blank($penanda->ttd_scan) || ! $disk->exists($penanda->ttd_scan)) {
            return null;
        }

        return 'data:'.($disk->mimeType($penanda->ttd_scan) ?: 'image/png').';base64,'.base64_encode($disk->get($penanda->ttd_scan));
    }

    public function jabatanTetap(PenandaTangan $penanda): bool
    {
        return in_array($penanda->kode, self::JABATAN_TETAP, true);
    }

    private function hapusBerkas(?string $jalur): void
    {
        if (filled($jalur) && str_starts_with($jalur, self::FOLDER_SCAN.'/')) {
            Storage::disk(PenandaTangan::DISK_SCAN)->delete($jalur);
        }
    }
};
?>

@php
    $kelasInput = 'w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-emerald-500 focus:outline-none';
    $kelasBerkas = 'block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-2 file:py-1.5 file:font-semibold file:text-emerald-700';
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Pejabat Sekolah</h1>
        <p class="mt-1 text-sm text-slate-500">Nama, gelar, dan NIP diambil dari Data Master GTK. Jabatan tanpa pejabat dicetak sebagai titik-titik.
            Golongan menentukan urutan di Daftar Hadir Guru: Kepala Sekolah → Waka → Kajur → Wali Kelas (otomatis dari rombel) → guru lain.</p>
    </div>

    <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <table class="w-full min-w-[56rem] text-left text-sm">
            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-4 py-3">Jabatan</th>
                    <th class="px-4 py-3">Golongan</th>
                    <th class="px-4 py-3">Pejabat</th>
                    <th class="px-4 py-3">Scan tanda tangan + stempel</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($this->daftar as $penanda)
                    @php $pratinjau = $this->pratinjauScan($penanda); @endphp
                    <tr wire:key="penanda-{{ $penanda->id }}" class="align-top">
                        <td class="px-4 py-3 font-semibold text-slate-800">{{ $penanda->jabatan }}</td>
                        <td class="px-4 py-3">
                            @if ($this->jabatanTetap($penanda))
                                <span class="text-xs text-slate-500">{{ $penanda->golongan->label() }}</span>
                            @else
                                <select wire:model="golongan.{{ $penanda->id }}" wire:change="simpanGolongan({{ $penanda->id }})" aria-label="Golongan {{ $penanda->jabatan }}" class="{{ $kelasInput }} w-40">
                                    @foreach (GolonganJabatan::cases() as $pilihanGolongan)
                                        <option value="{{ $pilihanGolongan->value }}">{{ $pilihanGolongan->label() }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex gap-2">
                                <select wire:model="pilihan.{{ $penanda->id }}" aria-label="Pejabat {{ $penanda->jabatan }}" class="{{ $kelasInput }}">
                                    <option value="">— Belum ditentukan —</option>
                                    @foreach ($this->gtk as $gtk)
                                        <option value="{{ $gtk->ptk_id }}">{{ $gtk->nama_lengkap }}{{ $gtk->nip ? ' · '.$gtk->nip : '' }}</option>
                                    @endforeach
                                </select>
                                <button type="button" wire:click="simpanPejabat({{ $penanda->id }})" wire:loading.attr="disabled" wire:target="simpanPejabat({{ $penanda->id }})"
                                    class="shrink-0 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="simpanPejabat({{ $penanda->id }})">Simpan</span>
                                    <span wire:loading wire:target="simpanPejabat({{ $penanda->id }})">...</span>
                                </button>
                            </div>
                            @error('pilihan.'.$penanda->id) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-start gap-3">
                                @if ($pratinjau)
                                    <img src="{{ $pratinjau }}" alt="Scan tanda tangan {{ $penanda->jabatan }}" class="h-14 w-28 rounded bg-slate-50 object-contain ring-1 ring-slate-200">
                                @else
                                    <span class="grid h-14 w-28 place-items-center rounded bg-slate-50 text-xs text-slate-400 ring-1 ring-slate-200">Belum ada</span>
                                @endif
                                <div class="min-w-0 flex-1 space-y-1">
                                    <input type="file" wire:model="scan.{{ $penanda->id }}" accept="image/png,image/jpeg" aria-label="Scan {{ $penanda->jabatan }}" class="{{ $kelasBerkas }}">
                                    <span wire:loading wire:target="scan.{{ $penanda->id }}" class="text-xs text-slate-500">Mengunggah...</span>
                                    @error('scan.'.$penanda->id) <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    <div class="flex gap-3">
                                        @if ($scan[$penanda->id] ?? null)
                                            <button type="button" wire:click="simpanScan({{ $penanda->id }})" wire:loading.attr="disabled" wire:target="simpanScan({{ $penanda->id }})"
                                                class="text-xs font-semibold text-emerald-700 hover:underline disabled:opacity-50">Simpan scan</button>
                                        @endif
                                        @if ($pratinjau)
                                            <button type="button" wire:loading.attr="disabled" wire:target="hapusScan({{ $penanda->id }})"
                                                x-on:click="$dispatch('konfirmasi', {
                                                    judul: 'Hapus scan tanda tangan?',
                                                    pesan: @js('Scan tanda tangan '.$penanda->jabatan.' dihapus; dokumen kembali memakai tanda tangan basah.'),
                                                    tombol: 'Ya, hapus',
                                                    bahaya: true,
                                                    aksi: () => $wire.hapusScan({{ $penanda->id }}),
                                                })"
                                                class="text-xs font-semibold text-rose-700 hover:underline disabled:opacity-50">Hapus scan</button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @unless ($this->jabatanTetap($penanda))
                                <button type="button" wire:loading.attr="disabled" wire:target="hapusJabatan({{ $penanda->id }})"
                                    x-on:click="$dispatch('konfirmasi', {
                                        judul: 'Hapus jabatan?',
                                        pesan: @js('Jabatan '.$penanda->jabatan.' beserta pejabatnya dihapus dari daftar penanda tangan.'),
                                        tombol: 'Ya, hapus',
                                        bahaya: true,
                                        aksi: () => $wire.hapusJabatan({{ $penanda->id }}),
                                    })"
                                    class="text-xs font-semibold text-rose-700 hover:underline disabled:opacity-50">Hapus</button>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <form wire:submit="tambahJabatan" class="flex max-w-2xl flex-wrap items-start gap-2 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
        <div class="min-w-0 flex-1">
            <label for="jabatan-baru" class="sr-only">Jabatan baru</label>
            <input id="jabatan-baru" type="text" wire:model="jabatanBaru" maxlength="100" placeholder="Jabatan baru, mis. Kajur TJKT" class="{{ $kelasInput }}">
            @error('jabatanBaru') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="golongan-baru" class="sr-only">Golongan jabatan baru</label>
            <select id="golongan-baru" wire:model="golonganBaru" class="{{ $kelasInput }} w-40">
                @foreach (GolonganJabatan::cases() as $pilihanGolongan)
                    <option value="{{ $pilihanGolongan->value }}">{{ $pilihanGolongan->label() }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" wire:loading.attr="disabled" wire:target="tambahJabatan"
            class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 disabled:opacity-50">
            <span wire:loading.remove wire:target="tambahJabatan">Tambah jabatan</span>
            <span wire:loading wire:target="tambahJabatan">Menambah...</span>
        </button>
    </form>

    <p class="text-xs text-slate-500">Scan disimpan di penyimpanan privat dan hanya ikut di PDF bila "Pakai tanda tangan scan" dinyalakan saat mencetak.</p>
</div>
