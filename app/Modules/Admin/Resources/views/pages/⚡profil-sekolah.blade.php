<?php

use App\Models\Pengaturan;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Home\Services\DataBeranda;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Profil sekolah untuk halaman publik (modul Home): umum, sambutan, visi misi tujuan, program keahlian.
 * Disimpan di tabel pengaturan. Foto di disk public/profil dengan nama dari server.
 */
new #[Layout('admin::layouts.app')] #[Title('Profil Sekolah')] class extends Component
{
    use WithFileUploads;

    private const string FOLDER_FOTO = 'profil';

    private const array JENIS_FOTO = ['png', 'jpg', 'jpeg', 'webp'];

    #[Url(except: 'umum')]
    public string $tab = 'umum';

    public string $tagline = '';

    public string $alamatTampilan = '';

    /** @var array<string, string> nama media (instagram, ...) => url; tanpa titik agar tidak dianggap jalur bertingkat */
    public array $mediaSosial = [];

    public ?TemporaryUploadedFile $fotoHero = null;

    public string $sambutan = '';

    public ?TemporaryUploadedFile $fotoKepsek = null;

    public string $visi = '';

    public string $misi = '';

    public string $tujuan = '';

    /** @var list<array{kunci: string, nama: string, deskripsi: string}> */
    public array $program = [];

    /** @var array<int, TemporaryUploadedFile|null> indeks program => foto baru */
    public array $fotoProgram = [];

    public ?string $pesan = null;

    public function mount(DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        if (! in_array($this->tab, ['umum', 'sambutan', 'arah', 'program'], true)) {
            $this->tab = 'umum';
        }

        $this->tagline = (string) Pengaturan::ambil(Pengaturan::TAGLINE);
        $this->alamatTampilan = (string) Pengaturan::ambil(Pengaturan::ALAMAT_TAMPILAN);
        $this->sambutan = (string) Pengaturan::ambil(Pengaturan::SAMBUTAN);
        $this->visi = (string) Pengaturan::ambil(Pengaturan::VISI);
        $this->misi = (string) Pengaturan::ambil(Pengaturan::MISI);
        $this->tujuan = (string) Pengaturan::ambil(Pengaturan::TUJUAN);

        foreach (array_keys(Pengaturan::MEDIA_SOSIAL) as $kunci) {
            $this->mediaSosial[$this->namaMedia($kunci)] = (string) Pengaturan::ambil($kunci);
        }

        $this->muatProgram($data);
    }

    public function pilihTab(string $tab): void
    {
        if (in_array($tab, ['umum', 'sambutan', 'arah', 'program'], true)) {
            $this->tab = $tab;
            $this->pesan = null;
            $this->resetValidation();
        }
    }

    #[Computed]
    public function kepalaSekolah(): ?Gtk
    {
        return app(DataBeranda::class)->kepalaSekolah();
    }

    #[Computed]
    public function alamatDapodik(): ?string
    {
        return app(DataBeranda::class)->alamatDapodik();
    }

    #[Computed]
    public function jumlahJurusanTanpaKelompok(): int
    {
        return Jurusan::query()->whereNull('kelompok')->count();
    }

    public function simpanUmum(): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $this->validate([
            'tagline' => ['nullable', 'string', 'max:160'],
            'alamatTampilan' => ['nullable', 'string', 'max:300'],
            'mediaSosial.*' => ['nullable', 'string', 'max:255', 'url:https', 'starts_with:https://'],
            'fotoHero' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:2048', 'dimensions:min_width=800,min_height=400'],
        ], [
            'mediaSosial.*.url' => 'Tautan harus alamat lengkap yang diawali https://.',
            'mediaSosial.*.starts_with' => 'Tautan harus diawali https://.',
        ], [
            'tagline' => 'tagline',
            'alamatTampilan' => 'alamat tampilan',
            'mediaSosial.*' => 'tautan',
            'fotoHero' => 'foto hero',
        ]);

        $nilai = [
            Pengaturan::TAGLINE => $this->rapikan($this->tagline),
            Pengaturan::ALAMAT_TAMPILAN => $this->rapikan($this->alamatTampilan),
        ];

        foreach (array_keys(Pengaturan::MEDIA_SOSIAL) as $kunci) {
            $nilai[$kunci] = $this->rapikan((string) ($this->mediaSosial[$this->namaMedia($kunci)] ?? ''));
        }

        if ($this->fotoHero) {
            $nilai[Pengaturan::FOTO_HERO] = $this->gantiFoto($this->fotoHero, Pengaturan::semua()[Pengaturan::FOTO_HERO] ?? null);
        }

        Pengaturan::simpan($nilai);

        $this->reset('fotoHero');
        $this->pesan = 'Bagian umum disimpan.';
    }

    public function simpanSambutan(): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $this->validate([
            'sambutan' => ['nullable', 'string', 'max:4000'],
            'fotoKepsek' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:2048', 'dimensions:min_width=300,min_height=300'],
        ], [], ['sambutan' => 'sambutan', 'fotoKepsek' => 'foto kepala sekolah']);

        $nilai = [Pengaturan::SAMBUTAN => $this->rapikan($this->sambutan)];

        if ($this->fotoKepsek) {
            $nilai[Pengaturan::FOTO_KEPSEK] = $this->gantiFoto($this->fotoKepsek, Pengaturan::semua()[Pengaturan::FOTO_KEPSEK] ?? null);
        }

        Pengaturan::simpan($nilai);

        $this->reset('fotoKepsek');
        $this->pesan = 'Sambutan disimpan.';
    }

    public function simpanArah(): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $this->validate([
            'visi' => ['nullable', 'string', 'max:600'],
            'misi' => ['nullable', 'string', 'max:3000'],
            'tujuan' => ['nullable', 'string', 'max:2000'],
        ], [], ['visi' => 'visi', 'misi' => 'misi', 'tujuan' => 'tujuan']);

        Pengaturan::simpan([
            Pengaturan::VISI => $this->rapikan($this->visi),
            Pengaturan::MISI => $this->rapikan($this->misi),
            Pengaturan::TUJUAN => $this->rapikan($this->tujuan),
        ]);

        $this->pesan = 'Visi, misi, dan tujuan disimpan.';
    }

    public function simpanProgram(DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $this->validate([
            'program' => ['array'],
            'program.*.kunci' => ['required', 'string'],
            'program.*.nama' => ['nullable', 'string', 'max:100'],
            'program.*.deskripsi' => ['nullable', 'string', 'max:300'],
            'fotoProgram.*' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:2048', 'dimensions:min_width=400,min_height=200'],
        ], [], [
            'program.*.nama' => 'nama tampilan',
            'program.*.deskripsi' => 'deskripsi',
            'fotoProgram.*' => 'foto',
        ]);

        // Kunci program datang dari browser: hanya kunci yang memang ada di data Master yang diterima.
        $kunciSah = array_column($data->programKeahlian(), 'kunci');
        $tersimpan = $data->profilProgramKeahlian();

        foreach ($this->program as $indeks => $isian) {
            $kunci = $isian['kunci'];

            if (! in_array($kunci, $kunciSah, true)) {
                continue;
            }

            $tersimpan[$kunci] = [
                'nama' => $this->rapikan($isian['nama'] ?? ''),
                'deskripsi' => $this->rapikan($isian['deskripsi'] ?? ''),
                'foto' => $tersimpan[$kunci]['foto'] ?? null,
            ];

            if (($foto = $this->fotoProgram[$indeks] ?? null) instanceof TemporaryUploadedFile) {
                $tersimpan[$kunci]['foto'] = $this->gantiFoto($foto, $tersimpan[$kunci]['foto']);
            }
        }

        Pengaturan::simpan([Pengaturan::PROGRAM_KEAHLIAN => json_encode($tersimpan, JSON_UNESCAPED_UNICODE)]);

        $this->fotoProgram = [];
        $this->muatProgram($data);
        $this->pesan = 'Program keahlian disimpan.';
    }

    public function hapusFoto(string $jenis): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $kunci = match ($jenis) {
            'hero' => Pengaturan::FOTO_HERO,
            'kepsek' => Pengaturan::FOTO_KEPSEK,
            default => null,
        };

        if ($kunci === null) {
            return;
        }

        $this->hapusBerkas(Pengaturan::semua()[$kunci] ?? null);
        Pengaturan::simpan([$kunci => null]);
        $this->pesan = 'Foto dihapus.';
    }

    public function hapusFotoProgram(int $indeks, DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $kunci = $this->program[$indeks]['kunci'] ?? null;
        $tersimpan = $data->profilProgramKeahlian();

        if ($kunci === null || ! isset($tersimpan[$kunci]['foto'])) {
            return;
        }

        $this->hapusBerkas($tersimpan[$kunci]['foto']);
        $tersimpan[$kunci]['foto'] = null;
        Pengaturan::simpan([Pengaturan::PROGRAM_KEAHLIAN => json_encode($tersimpan, JSON_UNESCAPED_UNICODE)]);

        $this->muatProgram($data);
        $this->pesan = 'Foto program keahlian dihapus.';
    }

    /**
     * Daftar program untuk form, beserta URL foto tersimpan (hanya untuk tampilan).
     *
     * @return list<array{kunci: string, kode: ?string, nama_dapodik: string, rombel: int, foto: ?string}>
     */
    #[Computed]
    public function infoProgram(): array
    {
        return array_map(fn (array $program): array => [
            'kunci' => $program['kunci'],
            'kode' => $program['kode'],
            'nama_dapodik' => $program['nama_dapodik'],
            'rombel' => $program['rombel'],
            'foto' => $program['foto'],
        ], app(DataBeranda::class)->programKeahlian());
    }

    private function muatProgram(DataBeranda $data): void
    {
        $tersimpan = $data->profilProgramKeahlian();

        $this->program = array_map(fn (array $program): array => [
            'kunci' => $program['kunci'],
            'nama' => (string) ($tersimpan[$program['kunci']]['nama'] ?? ''),
            'deskripsi' => (string) ($tersimpan[$program['kunci']]['deskripsi'] ?? ''),
        ], $data->programKeahlian());

        unset($this->infoProgram);
    }

    /**
     * Simpan foto baru dengan nama dari server, lalu hapus foto lama.
     */
    private function gantiFoto(TemporaryUploadedFile $foto, ?string $jalurLama): string
    {
        $jalurBaru = $foto->store(self::FOLDER_FOTO, 'public');
        $this->hapusBerkas($jalurLama);

        return $jalurBaru;
    }

    private function hapusBerkas(?string $jalur): void
    {
        if (filled($jalur) && str_starts_with($jalur, self::FOLDER_FOTO.'/')) {
            Storage::disk('public')->delete($jalur);
        }
    }

    private function rapikan(string $teks): ?string
    {
        $teks = trim(str_replace("\r\n", "\n", $teks));

        return $teks === '' ? null : $teks;
    }

    /**
     * "profil.instagram" → "instagram".
     */
    protected function namaMedia(string $kunci): string
    {
        return str($kunci)->afterLast('.')->toString();
    }

    /**
     * URL pratinjau unggahan yang belum disimpan, hanya untuk ekstensi gambar yang diizinkan.
     */
    protected function pratinjau(?TemporaryUploadedFile $foto): ?string
    {
        return $foto && in_array(strtolower($foto->getClientOriginalExtension()), self::JENIS_FOTO, true) ? $foto->temporaryUrl() : null;
    }
};
?>

@php
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-utama-500 focus:outline-none';
    $kelasTombol = 'rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50';
    $tabs = ['umum' => 'Umum', 'sambutan' => 'Sambutan', 'arah' => 'Visi, Misi, Tujuan', 'program' => 'Program Keahlian'];
@endphp

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Profil Sekolah</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">Isi halaman publik sekolah. Bagian yang dikosongkan tidak ditampilkan. Nama, alamat, telepon, dan email sekolah diambil dari Dapodik.</p>
        </div>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="rounded-lg px-3 py-2 text-sm font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50">Lihat halaman publik ↗</a>
    </div>

    <div class="flex flex-wrap gap-1 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200/70" role="tablist">
        @foreach ($tabs as $kode => $label)
            <button type="button" role="tab" wire:click="pilihTab('{{ $kode }}')" aria-selected="{{ $tab === $kode ? 'true' : 'false' }}"
                @class(['rounded-lg px-4 py-2 text-sm font-semibold', 'bg-utama-600 text-white' => $tab === $kode, 'text-slate-600 hover:bg-slate-100' => $tab !== $kode])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($pesan)
        <div class="flex items-start justify-between gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status" wire:key="pesan-{{ md5($pesan) }}">
            <span>{{ $pesan }}</span>
            <button type="button" wire:click="$set('pesan', null)" class="text-emerald-700 hover:text-emerald-900" aria-label="Tutup pesan"><x-sisfo.ikon nama="x-mark" class="size-4" /></button>
        </div>
    @endif

    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70">
        @if ($tab === 'umum')
            <form wire:submit="simpanUmum" class="space-y-5 text-sm">
                <div>
                    <label for="tagline" class="font-semibold text-slate-800">Tagline</label>
                    <input id="tagline" type="text" wire:model="tagline" maxlength="160" placeholder="Satu kalimat di bawah nama sekolah" class="{{ $kelasInput }}">
                    <p class="mt-1 text-xs text-slate-500">Juga dipakai sebagai deskripsi saat tautan dibagikan ke WhatsApp/Facebook.</p>
                    @error('tagline') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <p class="font-semibold text-slate-800">Foto hero (latar bagian atas)</p>
                    @php $hero = $this->pratinjau($fotoHero) ?? \App\Models\Pengaturan::urlBerkas(\App\Models\Pengaturan::FOTO_HERO); @endphp
                    @if ($hero)
                        <img src="{{ $hero }}" alt="Pratinjau foto hero" class="mt-2 h-40 w-full max-w-xl rounded-xl object-cover ring-1 ring-slate-200">
                    @endif
                    <input type="file" wire:model="fotoHero" accept="image/png,image/jpeg,image/webp" class="mt-2 block text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-utama-50 file:px-3 file:py-2 file:font-semibold file:text-utama-700">
                    <p class="mt-1 text-xs text-slate-500">JPG/PNG/WebP, maks. 2 MB, minimal 800×400 px. Mendatar lebih baik. <span wire:loading wire:target="fotoHero">Mengunggah...</span></p>
                    @error('fotoHero') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @if (\App\Models\Pengaturan::urlBerkas(\App\Models\Pengaturan::FOTO_HERO))
                        <button type="button" wire:click="hapusFoto('hero')" wire:confirm="Hapus foto hero? Bagian atas kembali memakai warna gradasi." class="mt-2 text-xs font-semibold text-rose-700 hover:underline">Hapus foto hero</button>
                    @endif
                </div>

                <div>
                    <label for="alamatTampilan" class="font-semibold text-slate-800">Alamat tampilan <span class="font-normal text-slate-500">(opsional)</span></label>
                    <textarea id="alamatTampilan" wire:model="alamatTampilan" rows="2" maxlength="300" class="{{ $kelasInput }}" placeholder="Kosongkan untuk memakai alamat dari Dapodik"></textarea>
                    @if ($this->alamatDapodik)
                        <p class="mt-1 text-xs text-slate-500">Dari Dapodik: {{ $this->alamatDapodik }}</p>
                    @endif
                    @error('alamatTampilan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <fieldset>
                    <legend class="font-semibold text-slate-800">Media sosial</legend>
                    <div class="mt-1 grid gap-3 sm:grid-cols-2">
                        @foreach (\App\Models\Pengaturan::MEDIA_SOSIAL as $kunci => $label)
                            @php $nama = $this->namaMedia($kunci); @endphp
                            <div wire:key="sosmed-{{ $nama }}">
                                <label for="sosmed-{{ $nama }}" class="text-xs font-medium text-slate-600">{{ $label }}</label>
                                <input id="sosmed-{{ $nama }}" type="url" wire:model="mediaSosial.{{ $nama }}" placeholder="https://..." class="{{ $kelasInput }}">
                                @error('mediaSosial.'.$nama) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>

                <button type="submit" wire:loading.attr="disabled" wire:target="simpanUmum,fotoHero" class="{{ $kelasTombol }}">
                    <span wire:loading.remove wire:target="simpanUmum">Simpan</span><span wire:loading wire:target="simpanUmum">Menyimpan...</span>
                </button>
            </form>
        @elseif ($tab === 'sambutan')
            <form wire:submit="simpanSambutan" class="space-y-5 text-sm">
                <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-slate-200">
                    <p class="text-xs text-slate-500">Kepala sekolah (otomatis dari Data Master)</p>
                    <p class="font-semibold text-slate-900">{{ $this->kepalaSekolah?->nama_lengkap ?? 'Belum ada GTK berjenis Kepala Sekolah di Data Master' }}</p>
                    <p class="mt-1 text-xs text-slate-500">Gelar diatur di Data Master → GTK.</p>
                </div>

                <div>
                    <label for="sambutan" class="font-semibold text-slate-800">Teks sambutan</label>
                    <textarea id="sambutan" wire:model="sambutan" rows="10" maxlength="4000" class="{{ $kelasInput }}" placeholder="Pisahkan paragraf dengan baris baru."></textarea>
                    <p class="mt-1 text-xs text-slate-500">Setiap baris menjadi satu paragraf. Kosongkan untuk menyembunyikan bagian sambutan.</p>
                    @error('sambutan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <p class="font-semibold text-slate-800">Foto kepala sekolah</p>
                    @php $kepsek = $this->pratinjau($fotoKepsek) ?? \App\Models\Pengaturan::urlBerkas(\App\Models\Pengaturan::FOTO_KEPSEK); @endphp
                    @if ($kepsek)
                        <img src="{{ $kepsek }}" alt="Pratinjau foto kepala sekolah" class="mt-2 h-48 w-40 rounded-xl object-cover ring-1 ring-slate-200">
                    @endif
                    <input type="file" wire:model="fotoKepsek" accept="image/png,image/jpeg,image/webp" class="mt-2 block text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-utama-50 file:px-3 file:py-2 file:font-semibold file:text-utama-700">
                    <p class="mt-1 text-xs text-slate-500">JPG/PNG/WebP, maks. 2 MB, minimal 300×300 px. Potret (tegak) lebih baik. <span wire:loading wire:target="fotoKepsek">Mengunggah...</span></p>
                    @error('fotoKepsek') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @if (\App\Models\Pengaturan::urlBerkas(\App\Models\Pengaturan::FOTO_KEPSEK))
                        <button type="button" wire:click="hapusFoto('kepsek')" wire:confirm="Hapus foto kepala sekolah?" class="mt-2 text-xs font-semibold text-rose-700 hover:underline">Hapus foto</button>
                    @endif
                </div>

                <button type="submit" wire:loading.attr="disabled" wire:target="simpanSambutan,fotoKepsek" class="{{ $kelasTombol }}">
                    <span wire:loading.remove wire:target="simpanSambutan">Simpan</span><span wire:loading wire:target="simpanSambutan">Menyimpan...</span>
                </button>
            </form>
        @elseif ($tab === 'arah')
            <form wire:submit="simpanArah" class="space-y-5 text-sm">
                <div>
                    <label for="visi" class="font-semibold text-slate-800">Visi</label>
                    <textarea id="visi" wire:model="visi" rows="3" maxlength="600" class="{{ $kelasInput }}"></textarea>
                    @error('visi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="misi" class="font-semibold text-slate-800">Misi</label>
                    <textarea id="misi" wire:model="misi" rows="7" maxlength="3000" class="{{ $kelasInput }}" placeholder="Satu misi per baris, tanpa nomor."></textarea>
                    <p class="mt-1 text-xs text-slate-500">Satu poin per baris. Nomor dibuat otomatis.</p>
                    @error('misi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tujuan" class="font-semibold text-slate-800">Tujuan</label>
                    <textarea id="tujuan" wire:model="tujuan" rows="4" maxlength="2000" class="{{ $kelasInput }}"></textarea>
                    @error('tujuan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="simpanArah" class="{{ $kelasTombol }}">
                    <span wire:loading.remove wire:target="simpanArah">Simpan</span><span wire:loading wire:target="simpanArah">Menyimpan...</span>
                </button>
            </form>
        @else
            @if ($this->jumlahJurusanTanpaKelompok > 0)
                <p class="mb-5 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                    {{ $this->jumlahJurusanTanpaKelompok }} jurusan belum punya kelompok, jadi nama lama dan baru tampil sebagai kartu terpisah.
                    @can(\App\Modules\Admin\Enums\IzinAdmin::LihatMaster->value)
                        <a href="{{ route('admin.master.jurusan') }}" wire:navigate class="font-semibold underline">Isi kelompok di Data Master → Jurusan</a>.
                    @endcan
                </p>
            @endif

            @if ($program === [])
                <p class="text-sm text-slate-500">Belum ada program keahlian dengan rombel di semester aktif. Jalankan Sinkron Dapodik terlebih dahulu.</p>
            @else
                <form wire:submit="simpanProgram" class="space-y-4 text-sm">
                    @foreach ($program as $indeks => $isian)
                        @php $info = $this->infoProgram[$indeks] ?? null; @endphp
                        <fieldset wire:key="program-{{ md5($isian['kunci']) }}" class="grid gap-4 rounded-xl p-4 ring-1 ring-slate-200 md:grid-cols-[1fr_2fr]">
                            <legend class="px-1 text-xs font-bold text-slate-700">{{ $info['kode'] ?? 'Tanpa kelompok' }} · {{ $info['rombel'] ?? 0 }} rombel aktif</legend>
                            <div>
                                @php $foto = $this->pratinjau($fotoProgram[$indeks] ?? null) ?? ($info['foto'] ?? null); @endphp
                                @if ($foto)
                                    <img src="{{ $foto }}" alt="Pratinjau foto" class="h-28 w-full rounded-lg object-cover ring-1 ring-slate-200">
                                @else
                                    <div class="flex h-28 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400">Belum ada foto</div>
                                @endif
                                <input type="file" wire:model="fotoProgram.{{ $indeks }}" accept="image/png,image/jpeg,image/webp" aria-label="Foto {{ $info['nama_dapodik'] ?? '' }}"
                                    class="mt-2 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-utama-50 file:px-2 file:py-1.5 file:font-semibold file:text-utama-700">
                                <span wire:loading wire:target="fotoProgram.{{ $indeks }}" class="text-xs text-slate-500">Mengunggah...</span>
                                @error('fotoProgram.'.$indeks) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                @if ($info['foto'] ?? null)
                                    <button type="button" wire:click="hapusFotoProgram({{ $indeks }})" wire:confirm="Hapus foto program keahlian ini?" class="mt-1 text-xs font-semibold text-rose-700 hover:underline">Hapus foto</button>
                                @endif
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <label for="program-nama-{{ $indeks }}" class="text-xs font-medium text-slate-600">Nama tampilan</label>
                                    <input id="program-nama-{{ $indeks }}" type="text" wire:model="program.{{ $indeks }}.nama" maxlength="100" placeholder="{{ $info['nama_dapodik'] ?? '' }}" class="{{ $kelasInput }}">
                                    <p class="mt-1 text-xs text-slate-500">Kosongkan untuk memakai nama Dapodik.</p>
                                    @error('program.'.$indeks.'.nama') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="program-deskripsi-{{ $indeks }}" class="text-xs font-medium text-slate-600">Deskripsi singkat</label>
                                    <textarea id="program-deskripsi-{{ $indeks }}" wire:model="program.{{ $indeks }}.deskripsi" rows="2" maxlength="300" class="{{ $kelasInput }}"></textarea>
                                    @error('program.'.$indeks.'.deskripsi') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </fieldset>
                    @endforeach
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpanProgram,fotoProgram" class="{{ $kelasTombol }}">
                        <span wire:loading.remove wire:target="simpanProgram">Simpan program keahlian</span><span wire:loading wire:target="simpanProgram">Menyimpan...</span>
                    </button>
                </form>
            @endif
        @endif
    </div>
</div>
