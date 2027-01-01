<?php

use App\Models\Pengaturan;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Home\Services\DataBeranda;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Jurusan;
use App\Modules\Master\Models\Sekolah;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Profil sekolah untuk halaman publik (modul Home): umum, sambutan, visi misi tujuan, program keahlian, galeri.
 * Disimpan di tabel pengaturan. Foto di disk public/profil dengan nama dari server.
 */
new #[Layout('admin::layouts.app')] #[Title('Profil Sekolah')] class extends Component
{
    use WithFileUploads;

    private const string FOLDER_FOTO = 'profil';

    private const array JENIS_FOTO = ['png', 'jpg', 'jpeg', 'webp'];

    private const array DAFTAR_TAB = ['umum', 'sambutan', 'arah', 'program', 'galeri'];

    #[Url(except: 'umum')]
    public string $tab = 'umum';

    public string $tagline = '';

    public string $alamatTampilan = '';

    public string $telepon = '';

    public string $whatsapp = '';

    public string $labelWhatsapp = '';

    public string $emailTampilan = '';

    public string $lokasiPeta = '';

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

    /** @var array<int, TemporaryUploadedFile|null> indeks program => logo baru */
    public array $logoProgram = [];

    /** @var list<string> keterangan galeri, sejajar dengan urutan galeri tersimpan */
    public array $keteranganGaleri = [];

    /** @var array<int, TemporaryUploadedFile> foto galeri yang akan ditambahkan */
    public array $fotoGaleri = [];


    public function mount(DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        if (! in_array($this->tab, self::DAFTAR_TAB, true)) {
            $this->tab = 'umum';
        }

        $this->tagline = (string) Pengaturan::ambil(Pengaturan::TAGLINE);
        $this->alamatTampilan = (string) Pengaturan::ambil(Pengaturan::ALAMAT_TAMPILAN);
        $this->telepon = (string) Pengaturan::ambil(Pengaturan::TELEPON);
        $this->whatsapp = (string) Pengaturan::ambil(Pengaturan::WHATSAPP);
        $this->labelWhatsapp = (string) Pengaturan::ambil(Pengaturan::LABEL_WHATSAPP);
        $this->emailTampilan = (string) Pengaturan::ambil(Pengaturan::EMAIL);
        $this->lokasiPeta = (string) Pengaturan::ambil(Pengaturan::PETA);
        $this->sambutan = (string) Pengaturan::ambil(Pengaturan::SAMBUTAN);
        $this->visi = (string) Pengaturan::ambil(Pengaturan::VISI);
        $this->misi = (string) Pengaturan::ambil(Pengaturan::MISI);
        $this->tujuan = (string) Pengaturan::ambil(Pengaturan::TUJUAN);

        foreach (array_keys(Pengaturan::MEDIA_SOSIAL) as $kunci) {
            $this->mediaSosial[$this->namaMedia($kunci)] = (string) Pengaturan::ambil($kunci);
        }

        $this->muatProgram($data);
        $this->muatGaleri($data);
    }

    public function pilihTab(string $tab): void
    {
        if (in_array($tab, self::DAFTAR_TAB, true)) {
            $this->tab = $tab;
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
    public function sekolahDapodik(): ?Sekolah
    {
        return app(DataBeranda::class)->sekolah();
    }

    /**
     * Tautan peta yang sedang dipakai halaman publik (isian atau koordinat Dapodik).
     */
    #[Computed]
    public function tautanPeta(): ?string
    {
        return app(DataBeranda::class)->tautanPeta();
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
            'telepon' => $this->aturanNomor(),
            'whatsapp' => $this->aturanNomor(),
            'labelWhatsapp' => ['nullable', 'string', 'max:40'],
            'emailTampilan' => ['nullable', 'string', 'email', 'max:100'],
            'lokasiPeta' => ['nullable', 'string', 'max:500', function (string $atribut, mixed $nilai, Closure $gagal): void {
                if (app(DataBeranda::class)->urlLokasiPeta((string) $nilai) === null) {
                    $gagal('Isi dengan link Google Maps (Bagikan → Salin link) atau koordinat, misalnya -0.048645, 109.3735017.');
                }
            }],
            'mediaSosial.*' => ['nullable', 'string', 'max:255', 'url:https', 'starts_with:https://'],
            'fotoHero' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:2048', 'dimensions:min_width=800,min_height=400'],
        ], [
            'mediaSosial.*.url' => 'Tautan harus alamat lengkap yang diawali https://.',
            'mediaSosial.*.starts_with' => 'Tautan harus diawali https://.',
            'telepon.regex' => 'Nomor hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
            'whatsapp.regex' => 'Nomor hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
        ], [
            'tagline' => 'tagline',
            'alamatTampilan' => 'alamat tampilan',
            'telepon' => 'telepon kantor',
            'whatsapp' => 'nomor WhatsApp',
            'labelWhatsapp' => 'label WhatsApp',
            'emailTampilan' => 'email tampilan',
            'lokasiPeta' => 'lokasi peta',
            'mediaSosial.*' => 'tautan',
            'fotoHero' => 'foto hero',
        ]);

        $nilai = [
            Pengaturan::TAGLINE => $this->rapikan($this->tagline),
            Pengaturan::ALAMAT_TAMPILAN => $this->rapikan($this->alamatTampilan),
            Pengaturan::TELEPON => $this->rapikan($this->telepon),
            Pengaturan::WHATSAPP => $this->rapikan($this->whatsapp),
            Pengaturan::LABEL_WHATSAPP => $this->rapikan($this->labelWhatsapp),
            Pengaturan::EMAIL => $this->rapikan($this->emailTampilan),
            Pengaturan::PETA => $this->rapikan($this->lokasiPeta),
        ];

        foreach (array_keys(Pengaturan::MEDIA_SOSIAL) as $kunci) {
            $nilai[$kunci] = $this->rapikan((string) ($this->mediaSosial[$this->namaMedia($kunci)] ?? ''));
        }

        if ($this->fotoHero) {
            $nilai[Pengaturan::FOTO_HERO] = $this->gantiFoto($this->fotoHero, Pengaturan::semua()[Pengaturan::FOTO_HERO] ?? null);
        }

        Pengaturan::simpan($nilai);

        $this->reset('fotoHero');
        unset($this->tautanPeta);
        $this->dispatch('toast', pesan: 'Bagian umum disimpan.');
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
        $this->dispatch('toast', pesan: 'Sambutan disimpan.');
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

        $this->dispatch('toast', pesan: 'Visi, misi, dan tujuan disimpan.');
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
            'logoProgram.*' => ['nullable', 'file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:1024', 'dimensions:min_width=100,min_height=100'],
        ], [], [
            'program.*.nama' => 'nama tampilan',
            'program.*.deskripsi' => 'deskripsi',
            'fotoProgram.*' => 'foto',
            'logoProgram.*' => 'logo',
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
                'logo' => $tersimpan[$kunci]['logo'] ?? null,
            ];

            if (($foto = $this->fotoProgram[$indeks] ?? null) instanceof TemporaryUploadedFile) {
                $tersimpan[$kunci]['foto'] = $this->gantiFoto($foto, $tersimpan[$kunci]['foto']);
            }

            if (($logo = $this->logoProgram[$indeks] ?? null) instanceof TemporaryUploadedFile) {
                $tersimpan[$kunci]['logo'] = $this->gantiFoto($logo, $tersimpan[$kunci]['logo']);
            }
        }

        Pengaturan::simpan([Pengaturan::PROGRAM_KEAHLIAN => json_encode($tersimpan, JSON_UNESCAPED_UNICODE)]);

        $this->fotoProgram = [];
        $this->logoProgram = [];
        $this->muatProgram($data);
        $this->dispatch('toast', pesan: 'Program keahlian disimpan.');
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
        $this->dispatch('toast', pesan: 'Foto dihapus.');
    }

    public function hapusFotoProgram(int $indeks, DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        if ($this->hapusBerkasProgram($indeks, 'foto', $data)) {
            $this->dispatch('toast', pesan: 'Foto program keahlian dihapus.');
        }
    }

    public function hapusLogoProgram(int $indeks, DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        if ($this->hapusBerkasProgram($indeks, 'logo', $data)) {
            $this->dispatch('toast', pesan: 'Logo program keahlian dihapus.');
        }
    }

    /**
     * Tambah foto galeri (bisa beberapa sekaligus) sampai batas Pengaturan::BATAS_GALERI.
     */
    public function tambahGaleri(DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $galeri = $data->galeriTersimpan();
        $sisa = max(0, Pengaturan::BATAS_GALERI - count($galeri));

        $this->validate([
            'fotoGaleri' => ['required', 'array', 'min:1', 'max:'.$sisa],
            'fotoGaleri.*' => ['file', 'mimes:'.implode(',', self::JENIS_FOTO), 'max:2048', 'dimensions:min_width=600,min_height=300'],
        ], [
            'fotoGaleri.required' => 'Pilih minimal satu foto.',
            'fotoGaleri.max' => $sisa === 0
                ? 'Galeri sudah penuh ('.Pengaturan::BATAS_GALERI.' foto). Hapus foto lama terlebih dahulu.'
                : 'Hanya bisa menambah '.$sisa.' foto lagi (maks. '.Pengaturan::BATAS_GALERI.').',
        ], ['fotoGaleri' => 'foto galeri', 'fotoGaleri.*' => 'foto']);

        foreach ($this->fotoGaleri as $foto) {
            $galeri[] = ['foto' => $this->gantiFoto($foto, null), 'keterangan' => null];
            $this->keteranganGaleri[] = '';
        }

        $this->simpanDaftarGaleri($galeri);

        $this->fotoGaleri = [];
        $this->dispatch('toast', pesan: 'Foto galeri ditambahkan.');
    }

    public function simpanKeteranganGaleri(DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $this->validate([
            'keteranganGaleri' => ['array'],
            'keteranganGaleri.*' => ['nullable', 'string', 'max:100'],
        ], [], ['keteranganGaleri.*' => 'keterangan']);

        $galeri = $data->galeriTersimpan();

        foreach ($galeri as $indeks => $item) {
            $galeri[$indeks]['keterangan'] = $this->rapikan((string) ($this->keteranganGaleri[$indeks] ?? ''));
        }

        $this->simpanDaftarGaleri($galeri);
        $this->muatGaleri($data);
        $this->dispatch('toast', pesan: 'Keterangan galeri disimpan.');
    }

    /**
     * Geser foto galeri satu langkah: arah -1 = naik, 1 = turun. Keterangan yang belum disimpan ikut bergeser.
     */
    public function geserGaleri(int $indeks, int $arah, DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $galeri = $data->galeriTersimpan();
        $tujuan = $indeks + ($arah < 0 ? -1 : 1);

        if (! isset($galeri[$indeks], $galeri[$tujuan])) {
            return;
        }

        [$galeri[$indeks], $galeri[$tujuan]] = [$galeri[$tujuan], $galeri[$indeks]];
        $this->simpanDaftarGaleri($galeri);

        $keterangan = array_pad($this->keteranganGaleri, count($galeri), '');
        [$keterangan[$indeks], $keterangan[$tujuan]] = [$keterangan[$tujuan], $keterangan[$indeks]];
        $this->keteranganGaleri = $keterangan;
        $this->dispatch('toast', pesan: 'Urutan galeri diubah.');
    }

    public function hapusGaleri(int $indeks, DataBeranda $data): void
    {
        $this->authorize(IzinAdmin::KelolaProfil->value);

        $galeri = $data->galeriTersimpan();

        if (! isset($galeri[$indeks])) {
            return;
        }

        $this->hapusBerkas($galeri[$indeks]['foto']);
        array_splice($galeri, $indeks, 1);
        $this->simpanDaftarGaleri($galeri);

        $keterangan = $this->keteranganGaleri;
        array_splice($keterangan, $indeks, 1);
        $this->keteranganGaleri = $keterangan;
        $this->dispatch('toast', pesan: 'Foto galeri dihapus.');
    }

    /**
     * URL foto galeri tersimpan untuk pratinjau di form.
     *
     * @return list<string>
     */
    #[Computed]
    public function urlGaleri(): array
    {
        return array_column(app(DataBeranda::class)->galeri(), 'url');
    }

    /**
     * Daftar program untuk form, beserta URL foto tersimpan (hanya untuk tampilan).
     *
     * @return list<array{kunci: string, kode: ?string, nama_dapodik: string, rombel: int, foto: ?string, logo: ?string}>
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
            'logo' => $program['logo'],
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

    private function muatGaleri(DataBeranda $data): void
    {
        $this->keteranganGaleri = array_map(fn (array $item): string => (string) $item['keterangan'], $data->galeriTersimpan());
    }

    /**
     * @param  list<array{foto: string, keterangan: ?string}>  $galeri
     */
    private function simpanDaftarGaleri(array $galeri): void
    {
        Pengaturan::simpan([Pengaturan::GALERI => $galeri === [] ? null : json_encode(array_values($galeri), JSON_UNESCAPED_UNICODE)]);
        unset($this->urlGaleri);
    }

    /**
     * Hapus foto atau logo satu program keahlian beserta berkasnya.
     */
    private function hapusBerkasProgram(int $indeks, string $jenis, DataBeranda $data): bool
    {
        $kunci = $this->program[$indeks]['kunci'] ?? null;
        $tersimpan = $data->profilProgramKeahlian();

        if ($kunci === null || ! in_array($jenis, ['foto', 'logo'], true) || blank($tersimpan[$kunci][$jenis] ?? null)) {
            return false;
        }

        $this->hapusBerkas($tersimpan[$kunci][$jenis]);
        $tersimpan[$kunci][$jenis] = null;
        Pengaturan::simpan([Pengaturan::PROGRAM_KEAHLIAN => json_encode($tersimpan, JSON_UNESCAPED_UNICODE)]);
        $this->muatProgram($data);

        return true;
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

    /**
     * Aturan nomor telepon/WhatsApp: karakter yang lazim dan minimal 8 digit.
     *
     * @return array<int, mixed>
     */
    private function aturanNomor(): array
    {
        return ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/', function (string $atribut, mixed $nilai, Closure $gagal): void {
            if (strlen((string) preg_replace('/\D/', '', (string) $nilai)) < 8) {
                $gagal('Nomor minimal 8 digit.');
            }
        }];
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
    $tabs = ['umum' => 'Umum', 'sambutan' => 'Sambutan', 'arah' => 'Visi, Misi, Tujuan', 'program' => 'Program Keahlian', 'galeri' => 'Galeri'];
    $kelasBerkas = 'mt-2 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-utama-50 file:px-2 file:py-1.5 file:font-semibold file:text-utama-700';
@endphp

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Profil Sekolah</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">Isi halaman publik sekolah. Bagian yang dikosongkan tidak ditampilkan. Nama sekolah diambil dari Dapodik; alamat, telepon, dan email juga, kecuali diganti di tab Umum.</p>
        </div>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="rounded-lg px-3 py-2 text-sm font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50">Lihat halaman publik ↗</a>
    </div>

    <div class="flex flex-wrap gap-1 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200/70" role="tablist">
        @foreach ($tabs as $kode => $label)
            <button type="button" role="tab" wire:click="pilihTab('{{ $kode }}')" aria-selected="{{ $tab === $kode ? 'true' : 'false' }}"
                @class(['rounded-lg px-4 py-2 text-sm font-semibold', 'bg-utama-600 text-white' => $tab === $kode, 'text-slate-600 hover:bg-slate-100' => $tab !== $kode])>{{ $label }}</button>
        @endforeach
    </div>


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
                    <p class="font-semibold text-slate-800">Foto hero (cadangan)</p>
                    <p class="mt-0.5 text-xs text-slate-500">Bagian atas memakai kolase 3 foto pertama dari tab Galeri. Foto ini dipakai sebagai latar bila galeri masih kosong.</p>
                    @php $hero = $this->pratinjau($fotoHero) ?? \App\Models\Pengaturan::urlBerkas(\App\Models\Pengaturan::FOTO_HERO); @endphp
                    @if ($hero)
                        <img src="{{ $hero }}" alt="Pratinjau foto hero" class="mt-2 h-40 w-full max-w-xl rounded-xl object-cover ring-1 ring-slate-200">
                    @endif
                    <input type="file" wire:model="fotoHero" accept="image/png,image/jpeg,image/webp" class="mt-2 block text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-utama-50 file:px-3 file:py-2 file:font-semibold file:text-utama-700">
                    <p class="mt-1 text-xs text-slate-500">JPG/PNG/WebP, maks. 2 MB, minimal 800×400 px. Mendatar lebih baik. <span wire:loading wire:target="fotoHero">Mengunggah...</span></p>
                    @error('fotoHero') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @if (\App\Models\Pengaturan::urlBerkas(\App\Models\Pengaturan::FOTO_HERO))
                        <button type="button" wire:loading.attr="disabled" wire:target="hapusFoto('hero')"
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Hapus foto hero?',
                            pesan: 'Bagian atas beranda kembali memakai warna gradasi.',
                            tombol: 'Ya, hapus',
                            bahaya: true,
                            aksi: () => $wire.hapusFoto('hero'),
                        })" class="mt-2 text-xs font-semibold text-rose-700 hover:underline">Hapus foto hero</button>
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
                    <legend class="font-semibold text-slate-800">Kontak</legend>
                    <p class="mt-0.5 text-xs text-slate-500">Telepon dan email yang dikosongkan memakai data Dapodik. Pakai nomor kantor atau humas, bukan nomor pribadi, karena tampil di halaman publik.</p>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="telepon" class="text-xs font-medium text-slate-600">Telepon kantor</label>
                            <input id="telepon" type="tel" wire:model="telepon" maxlength="20" placeholder="{{ $this->sekolahDapodik?->nomor_telepon ?? '(0561) …' }}" class="{{ $kelasInput }}">
                            @if ($this->sekolahDapodik?->nomor_telepon)
                                <p class="mt-1 text-xs text-slate-500">Dari Dapodik: {{ $this->sekolahDapodik->nomor_telepon }}</p>
                            @endif
                            @error('telepon') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="emailTampilan" class="text-xs font-medium text-slate-600">Email</label>
                            <input id="emailTampilan" type="email" wire:model="emailTampilan" maxlength="100" placeholder="{{ $this->sekolahDapodik?->email ?? 'info@sekolah.sch.id' }}" class="{{ $kelasInput }}">
                            @if ($this->sekolahDapodik?->email)
                                <p class="mt-1 text-xs text-slate-500">Dari Dapodik: {{ $this->sekolahDapodik->email }}</p>
                            @endif
                            @error('emailTampilan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="whatsapp" class="text-xs font-medium text-slate-600">Nomor WhatsApp</label>
                            <input id="whatsapp" type="tel" wire:model="whatsapp" maxlength="20" placeholder="0812-3456-7890" class="{{ $kelasInput }}">
                            <p class="mt-1 text-xs text-slate-500">Kosongkan untuk menyembunyikan tombol WhatsApp. Nomor Indonesia (08… atau +62…).</p>
                            @error('whatsapp') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="labelWhatsapp" class="text-xs font-medium text-slate-600">Label WhatsApp <span class="font-normal text-slate-400">(opsional)</span></label>
                            <input id="labelWhatsapp" type="text" wire:model="labelWhatsapp" maxlength="40" placeholder="Misalnya: Humas, Info SPMB" class="{{ $kelasInput }}">
                            @error('labelWhatsapp') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="lokasiPeta" class="text-xs font-medium text-slate-600">Lokasi peta <span class="font-normal text-slate-400">(opsional)</span></label>
                            <input id="lokasiPeta" type="text" wire:model="lokasiPeta" maxlength="500" placeholder="https://maps.app.goo.gl/… atau -0.048645, 109.3735017" class="{{ $kelasInput }}">
                            @php
                                $koordinatDapodik = $this->sekolahDapodik && is_numeric($this->sekolahDapodik->lintang) && is_numeric($this->sekolahDapodik->bujur)
                                    ? ' ('.(float) $this->sekolahDapodik->lintang.', '.(float) $this->sekolahDapodik->bujur.')'
                                    : '';
                            @endphp
                            <p class="mt-1 text-xs text-slate-500">
                                Buka Google Maps → cari sekolah → <b>Bagikan</b> → <b>Salin link</b>, lalu tempel di sini. Boleh juga koordinat "lintang, bujur". Kosongkan untuk memakai koordinat Dapodik{{ $koordinatDapodik }}.
                                @if ($this->tautanPeta)
                                    <a href="{{ $this->tautanPeta }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-utama-700 hover:underline">Coba buka ↗</a>
                                @endif
                            </p>
                            @error('lokasiPeta') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </fieldset>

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
                        <button type="button" wire:loading.attr="disabled" wire:target="hapusFoto('kepsek')"
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Hapus foto kepala sekolah?',
                            pesan: 'Foto kepala sekolah dihapus dari beranda.',
                            tombol: 'Ya, hapus',
                            bahaya: true,
                            aksi: () => $wire.hapusFoto('kepsek'),
                        })" class="mt-2 text-xs font-semibold text-rose-700 hover:underline">Hapus foto</button>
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
        @elseif ($tab === 'program')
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
                        <fieldset wire:key="program-{{ md5($isian['kunci']) }}" class="grid gap-4 rounded-xl p-4 ring-1 ring-slate-200 md:grid-cols-[9rem_1fr_2fr]">
                            <legend class="px-1 text-xs font-bold text-slate-700">{{ $info['kode'] ?? 'Tanpa kelompok' }} · {{ $info['rombel'] ?? 0 }} rombel aktif</legend>
                            <div>
                                <p class="text-xs font-medium text-slate-600">Logo</p>
                                @php $logo = $this->pratinjau($logoProgram[$indeks] ?? null) ?? ($info['logo'] ?? null); @endphp
                                <div class="mt-1 flex h-28 items-center justify-center rounded-lg bg-white p-2 ring-1 ring-slate-200">
                                    @if ($logo)
                                        <img src="{{ $logo }}" alt="Pratinjau logo" class="max-h-full max-w-full object-contain">
                                    @else
                                        <span class="text-xs text-slate-400">Belum ada logo</span>
                                    @endif
                                </div>
                                <input type="file" wire:model="logoProgram.{{ $indeks }}" accept="image/png,image/jpeg,image/webp" aria-label="Logo {{ $info['nama_dapodik'] ?? '' }}" class="{{ $kelasBerkas }}">
                                <span wire:loading wire:target="logoProgram.{{ $indeks }}" class="text-xs text-slate-500">Mengunggah...</span>
                                @error('logoProgram.'.$indeks) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                @if ($info['logo'] ?? null)
                                    <button type="button" wire:loading.attr="disabled" wire:target="hapusLogoProgram({{ $indeks }})"
                                    x-on:click="$dispatch('konfirmasi', {
                                        judul: 'Hapus logo program keahlian?',
                                        pesan: 'Logo program keahlian ini dihapus dari beranda.',
                                        tombol: 'Ya, hapus',
                                        bahaya: true,
                                        aksi: () => $wire.hapusLogoProgram({{ $indeks }}),
                                    })" class="mt-1 text-xs font-semibold text-rose-700 hover:underline">Hapus logo</button>
                                @endif
                            </div>
                            <div>
                                <p class="text-xs font-medium text-slate-600">Foto sampul <span class="font-normal text-slate-400">(opsional)</span></p>
                                @php $foto = $this->pratinjau($fotoProgram[$indeks] ?? null) ?? ($info['foto'] ?? null); @endphp
                                @if ($foto)
                                    <img src="{{ $foto }}" alt="Pratinjau foto" class="mt-1 h-28 w-full rounded-lg object-cover ring-1 ring-slate-200">
                                @else
                                    <div class="mt-1 flex h-28 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400">Belum ada foto</div>
                                @endif
                                <input type="file" wire:model="fotoProgram.{{ $indeks }}" accept="image/png,image/jpeg,image/webp" aria-label="Foto {{ $info['nama_dapodik'] ?? '' }}" class="{{ $kelasBerkas }}">
                                <span wire:loading wire:target="fotoProgram.{{ $indeks }}" class="text-xs text-slate-500">Mengunggah...</span>
                                @error('fotoProgram.'.$indeks) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                @if ($info['foto'] ?? null)
                                    <button type="button" wire:loading.attr="disabled" wire:target="hapusFotoProgram({{ $indeks }})"
                                    x-on:click="$dispatch('konfirmasi', {
                                        judul: 'Hapus foto program keahlian?',
                                        pesan: 'Foto program keahlian ini dihapus dari beranda.',
                                        tombol: 'Ya, hapus',
                                        bahaya: true,
                                        aksi: () => $wire.hapusFotoProgram({{ $indeks }}),
                                    })" class="mt-1 text-xs font-semibold text-rose-700 hover:underline">Hapus foto</button>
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
                    <p class="text-xs text-slate-500">Logo: JPG/PNG/WebP, maks. 1 MB, minimal 100×100 px, latar transparan atau putih lebih rapi. Foto sampul: maks. 2 MB, minimal 400×200 px.</p>
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpanProgram,fotoProgram,logoProgram" class="{{ $kelasTombol }}">
                        <span wire:loading.remove wire:target="simpanProgram">Simpan program keahlian</span><span wire:loading wire:target="simpanProgram">Menyimpan...</span>
                    </button>
                </form>
            @endif
        @else
            @php $sisaGaleri = \App\Models\Pengaturan::BATAS_GALERI - count($this->urlGaleri); @endphp
            <div class="space-y-6 text-sm">
                <p class="text-slate-500">Foto suasana sekolah. <b class="text-slate-700">3 foto pertama</b> tampil sebagai kolase di bagian atas halaman publik, foto ke-2 menjadi latar sambutan. Maks. {{ \App\Models\Pengaturan::BATAS_GALERI }} foto.</p>

                @if ($sisaGaleri > 0)
                    <form wire:submit="tambahGaleri" class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                        <label for="fotoGaleri" class="font-semibold text-slate-800">Tambah foto <span class="font-normal text-slate-500">(sisa {{ $sisaGaleri }})</span></label>
                        <input id="fotoGaleri" type="file" multiple wire:model="fotoGaleri" accept="image/png,image/jpeg,image/webp" class="{{ $kelasBerkas }} text-sm">
                        <p class="mt-1 text-xs text-slate-500">JPG/PNG/WebP, maks. 2 MB per foto, minimal 600×300 px. Boleh pilih beberapa sekaligus. <span wire:loading wire:target="fotoGaleri">Mengunggah...</span></p>
                        @error('fotoGaleri') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        @foreach ($errors->get('fotoGaleri.*') as $pesanGalat)
                            <p class="mt-1 text-xs text-rose-600">{{ $pesanGalat[0] }}</p>
                        @endforeach
                        <button type="submit" wire:loading.attr="disabled" wire:target="tambahGaleri,fotoGaleri" class="mt-3 {{ $kelasTombol }}">
                            <span wire:loading.remove wire:target="tambahGaleri">Tambahkan ke galeri</span><span wire:loading wire:target="tambahGaleri">Menyimpan...</span>
                        </button>
                    </form>
                @else
                    <p class="rounded-lg bg-amber-50 px-4 py-3 text-amber-800 ring-1 ring-amber-200">Galeri sudah penuh. Hapus foto lama untuk menambah yang baru.</p>
                @endif

                @if ($this->urlGaleri === [])
                    <p class="text-slate-500">Belum ada foto di galeri.</p>
                @else
                    <form wire:submit="simpanKeteranganGaleri" class="space-y-3">
                        <ol class="grid gap-3 md:grid-cols-2">
                            @foreach ($this->urlGaleri as $indeks => $url)
                                <li wire:key="galeri-{{ md5($url) }}" class="flex gap-3 rounded-xl p-3 ring-1 ring-slate-200">
                                    <div class="relative shrink-0">
                                        <img src="{{ $url }}" alt="Foto galeri {{ $indeks + 1 }}" class="h-24 w-36 rounded-lg object-cover">
                                        <span class="absolute top-1 left-1 rounded bg-black/60 px-1.5 text-xs font-bold text-white">{{ $indeks + 1 }}</span>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <label for="keterangan-{{ $indeks }}" class="text-xs font-medium text-slate-600">Keterangan</label>
                                        <input id="keterangan-{{ $indeks }}" type="text" wire:model="keteranganGaleri.{{ $indeks }}" maxlength="100" class="{{ $kelasInput }}">
                                        @error('keteranganGaleri.'.$indeks) <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                        <div class="mt-2 flex items-center gap-3 text-xs font-semibold">
                                            <button type="button" wire:click="geserGaleri({{ $indeks }}, -1)" wire:loading.attr="disabled" @disabled($loop->first) class="text-slate-600 hover:text-utama-700 disabled:opacity-30" aria-label="Naikkan">↑ Naik</button>
                                            <button type="button" wire:click="geserGaleri({{ $indeks }}, 1)" wire:loading.attr="disabled" @disabled($loop->last) class="text-slate-600 hover:text-utama-700 disabled:opacity-30" aria-label="Turunkan">↓ Turun</button>
                                            <button type="button" wire:loading.attr="disabled" wire:target="hapusGaleri({{ $indeks }})"
                                            x-on:click="$dispatch('konfirmasi', {
                                                judul: 'Hapus foto dari galeri?',
                                                pesan: 'Foto ini dihapus dari galeri beranda.',
                                                tombol: 'Ya, hapus',
                                                bahaya: true,
                                                aksi: () => $wire.hapusGaleri({{ $indeks }}),
                                            })" class="ml-auto text-rose-700 hover:underline disabled:opacity-50">Hapus</button>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                        <button type="submit" wire:loading.attr="disabled" wire:target="simpanKeteranganGaleri" class="{{ $kelasTombol }}">
                            <span wire:loading.remove wire:target="simpanKeteranganGaleri">Simpan keterangan</span><span wire:loading wire:target="simpanKeteranganGaleri">Menyimpan...</span>
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
