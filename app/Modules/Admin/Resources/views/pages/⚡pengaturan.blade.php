<?php

use App\Models\Pengaturan;
use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Exceptions\DapodikException;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\Sekolah;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Services\DapodikClient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Pengaturan aplikasi: identitas (nama, logo), koneksi Dapodik, dan semester aktif.
 */
new #[Layout('admin::layouts.app')] #[Title('Pengaturan')] class extends Component
{
    use WithFileUploads;

    #[Url(except: 'identitas')]
    public string $tab = 'identitas';

    public string $namaAplikasi = '';

    public string $namaSekolah = '';

    public ?TemporaryUploadedFile $logo = null;

    public string $alamatIp = '';

    public string $port = '5774';

    public string $npsn = '';

    /** Tidak pernah diisi dari database; kosong berarti token lama tetap dipakai. */
    public string $token = '';

    /** @var array{berhasil: bool, pesan: string}|null */
    public ?array $hasilTes = null;

    public string $semesterPilihan = '';

    public ?string $pesan = null;

    public function mount(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);

        if (! in_array($this->tab, ['identitas', 'koneksi', 'semester'], true)) {
            $this->tab = 'identitas';
        }

        $this->namaAplikasi = (string) Pengaturan::ambil(Pengaturan::NAMA_APLIKASI);
        $this->namaSekolah = (string) Pengaturan::ambil(Pengaturan::NAMA_SEKOLAH);

        if ($koneksi = KoneksiDapodik::query()->first()) {
            $this->alamatIp = (string) $koneksi->alamat_ip;
            $this->port = (string) $koneksi->port;
            $this->npsn = (string) $koneksi->npsn;
        }

        $this->semesterPilihan = (string) Semester::query()->where('aktif', true)->value('semester_id');
    }

    public function pilihTab(string $tab): void
    {
        $this->tab = in_array($tab, ['identitas', 'koneksi', 'semester'], true) ? $tab : 'identitas';
        $this->reset('pesan', 'hasilTes');
        $this->resetValidation();
    }

    #[Computed]
    public function sekolah(): ?Sekolah
    {
        return Sekolah::query()->first();
    }

    #[Computed]
    public function adaToken(): bool
    {
        return filled(KoneksiDapodik::query()->value('token'));
    }

    /**
     * @return Collection<int, Semester>
     */
    #[Computed]
    public function daftarSemester(): Collection
    {
        return Semester::query()->orderByDesc('semester_id')->get();
    }

    public function simpanIdentitas(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);

        $data = $this->validate([
            'namaAplikasi' => ['required', 'string', 'max:30'],
            'namaSekolah' => ['required', 'string', 'max:60'],
        ], attributes: ['namaAplikasi' => 'nama aplikasi', 'namaSekolah' => 'nama sekolah']);

        Pengaturan::simpan([
            Pengaturan::NAMA_APLIKASI => trim($data['namaAplikasi']),
            Pengaturan::NAMA_SEKOLAH => trim($data['namaSekolah']),
        ]);

        $this->pesan = 'Identitas aplikasi tersimpan. Muat ulang halaman untuk melihat perubahan di sidebar.';
    }

    public function simpanLogo(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);

        $this->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=128,min_height=128'],
        ], attributes: ['logo' => 'logo']);

        $logoLama = Pengaturan::semua()[Pengaturan::LOGO] ?? null;
        $jalurBaru = $this->logo->store('identitas', 'public');

        Pengaturan::simpan([Pengaturan::LOGO => $jalurBaru]);

        if (filled($logoLama)) {
            Storage::disk('public')->delete($logoLama);
        }

        $this->reset('logo');
        $this->pesan = 'Logo baru tersimpan.';
    }

    public function pakaiLogoBawaan(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);

        $logoLama = Pengaturan::semua()[Pengaturan::LOGO] ?? null;

        Pengaturan::simpan([Pengaturan::LOGO => null]);

        if (filled($logoLama)) {
            Storage::disk('public')->delete($logoLama);
        }

        $this->pesan = 'Kembali memakai logo bawaan.';
    }

    public function simpanKoneksi(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);

        $data = $this->validasiKoneksi();
        $koneksi = KoneksiDapodik::query()->firstOrNew();

        $koneksi->fill([
            'alamat_ip' => $data['alamatIp'],
            'port' => (int) $data['port'],
            'npsn' => $data['npsn'],
            ...(filled($data['token']) ? ['token' => $data['token']] : []),
        ])->save();

        $this->reset('token', 'hasilTes');
        $this->pesan = 'Koneksi Dapodik tersimpan.';
    }

    public function tesKoneksi(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);
        $this->reset('pesan');

        $data = $this->validasiKoneksi();

        $koneksi = new KoneksiDapodik([
            'alamat_ip' => $data['alamatIp'],
            'port' => (int) $data['port'],
            'npsn' => $data['npsn'],
            'token' => filled($data['token']) ? $data['token'] : KoneksiDapodik::query()->value('token'),
        ]);

        try {
            $sekolah = (new DapodikClient($koneksi))->ambil('getSekolah');

            if (array_is_list($sekolah) || ! isset($sekolah['sekolah_id'])) {
                throw new DapodikException('Data sekolah dari Dapodik tidak dikenali.');
            }

            $npsnDapodik = trim((string) ($sekolah['npsn'] ?? ''));

            $this->hasilTes = $npsnDapodik === $data['npsn']
                ? ['berhasil' => true, 'pesan' => 'Terhubung ke Dapodik: '.($sekolah['nama'] ?? 'sekolah').'. Jangan lupa simpan bila ada perubahan.']
                : ['berhasil' => false, 'pesan' => "Terhubung, tetapi NPSN dari Dapodik ({$npsnDapodik}) tidak sama dengan NPSN yang diisi."];
        } catch (DapodikException $e) {
            $this->hasilTes = ['berhasil' => false, 'pesan' => $e->getMessage()];
        } catch (Throwable $e) {
            Log::warning('Tes koneksi Dapodik gagal tak terduga', ['kelas' => $e::class]);
            $this->hasilTes = ['berhasil' => false, 'pesan' => 'Tes koneksi gagal karena kesalahan tak terduga. Coba lagi atau hubungi pengembang.'];
        }
    }

    public function simpanSemester(): void
    {
        $this->authorize(IzinAdmin::KelolaPengaturan->value);

        $this->validate([
            'semesterPilihan' => ['required', Rule::exists('master_semester', 'semester_id')],
        ], attributes: ['semesterPilihan' => 'semester']);

        DB::transaction(function (): void {
            Semester::query()->where('aktif', true)->update(['aktif' => false]);
            Semester::query()->whereKey($this->semesterPilihan)->update(['aktif' => true]);
        });

        unset($this->daftarSemester);
        $this->pesan = 'Semester aktif diperbarui.';
    }

    /**
     * @return array{alamatIp: string, port: string, npsn: string, token: string}
     */
    private function validasiKoneksi(): array
    {
        return $this->validate([
            'alamatIp' => ['required', 'ip'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'npsn' => ['required', 'digits:8'],
            'token' => [$this->adaToken ? 'nullable' : 'required', 'string', 'max:255'],
        ], attributes: ['alamatIp' => 'alamat IP', 'port' => 'port', 'npsn' => 'NPSN', 'token' => 'token']);
    }
};
?>

<div class="space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Pengaturan</h1>
        <p class="mt-1 text-sm text-slate-500">Identitas aplikasi, koneksi Dapodik, dan semester aktif.</p>
    </div>

    <nav class="flex gap-1 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200/70" aria-label="Tab pengaturan">
        @foreach (['identitas' => 'Identitas', 'koneksi' => 'Koneksi Dapodik', 'semester' => 'Semester Aktif'] as $kode => $label)
            <button type="button" wire:click="pilihTab('{{ $kode }}')" @if ($tab === $kode) aria-current="page" @endif
                @class([
                    'flex-1 rounded-lg px-3 py-2 text-sm font-semibold transition-colors',
                    'bg-utama-600 text-white shadow-sm' => $tab === $kode,
                    'text-slate-600 hover:bg-slate-100' => $tab !== $kode,
                ])>{{ $label }}</button>
        @endforeach
    </nav>

    @if ($pesan)
        <div class="flex items-start justify-between gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">
            <span>{{ $pesan }}</span>
            <button type="button" wire:click="$set('pesan', null)" aria-label="Tutup pesan"><x-sisfo.ikon nama="x-mark" class="size-4" /></button>
        </div>
    @endif

    @if ($tab === 'identitas')
        <div class="grid gap-5 lg:grid-cols-2">
            <form wire:submit="simpanIdentitas" class="space-y-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                <h2 class="font-bold text-slate-900">Nama aplikasi</h2>
                <div>
                    <label for="namaAplikasi" class="text-sm font-medium text-slate-700">Nama aplikasi</label>
                    <input id="namaAplikasi" type="text" wire:model="namaAplikasi" class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                    @error('namaAplikasi') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="namaSekolah" class="text-sm font-medium text-slate-700">Nama sekolah (singkat)</label>
                    <input id="namaSekolah" type="text" wire:model="namaSekolah" class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                    @error('namaSekolah') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                </div>
                <p class="text-xs text-slate-500">Tampil di judul tab browser dan sidebar, misalnya "{{ $namaAplikasi }} {{ $namaSekolah }}".</p>
                <button type="submit" wire:loading.attr="disabled" wire:target="simpanIdentitas" class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="simpanIdentitas">Simpan</span><span wire:loading wire:target="simpanIdentitas">Menyimpan...</span>
                </button>
            </form>

            <form wire:submit="simpanLogo" class="space-y-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                <h2 class="font-bold text-slate-900">Logo</h2>
                <div class="flex items-center gap-4">
                    <img src="{{ $logo && in_array(strtolower($logo->getClientOriginalExtension()), ['png', 'jpg', 'jpeg', 'webp'], true) ? $logo->temporaryUrl() : Pengaturan::urlLogo() }}"
                        alt="Logo" class="size-20 rounded-xl object-contain ring-1 ring-slate-200">
                    <div class="text-xs text-slate-500">PNG, JPG, atau WebP. Maksimal 1 MB, minimal 128×128 piksel.</div>
                </div>
                <div>
                    <label for="logo" class="sr-only">Pilih logo</label>
                    <input id="logo" type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-utama-50 file:px-3 file:py-2 file:font-semibold file:text-utama-700 hover:file:bg-utama-100">
                    <p wire:loading wire:target="logo" class="mt-1 text-xs text-slate-500">Mengunggah...</p>
                    @error('logo') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="logo,simpanLogo" class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="simpanLogo">Simpan logo</span><span wire:loading wire:target="simpanLogo">Menyimpan...</span>
                    </button>
                    <button type="button" wire:click="pakaiLogoBawaan" wire:confirm="Kembali memakai logo bawaan? Logo unggahan akan dihapus."
                        wire:loading.attr="disabled" wire:target="pakaiLogoBawaan" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100 disabled:opacity-50">Pakai logo bawaan</button>
                </div>
            </form>

            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-2">
                <h2 class="font-bold text-slate-900">Identitas resmi dari Dapodik</h2>
                <p class="mt-1 text-xs text-slate-500">Hanya dibaca. Diperbarui setiap sinkron Dapodik.</p>
                @if ($this->sekolah)
                    <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        @foreach ([
                            'Nama' => $this->sekolah->nama,
                            'NPSN' => $this->sekolah->npsn,
                            'Bentuk / status' => trim(($this->sekolah->bentuk_pendidikan ?? '').' '.($this->sekolah->status_sekolah ?? '')),
                            'Alamat' => collect([$this->sekolah->alamat_jalan, $this->sekolah->desa_kelurahan, $this->sekolah->kecamatan, $this->sekolah->kabupaten_kota, $this->sekolah->provinsi])->filter()->implode(', '),
                            'Telepon' => $this->sekolah->nomor_telepon,
                            'Email' => $this->sekolah->email,
                            'Website' => $this->sekolah->website,
                        ] as $label => $isi)
                            <div>
                                <dt class="text-xs font-medium text-slate-500">{{ $label }}</dt>
                                <dd class="text-slate-800">{{ filled($isi) ? $isi : '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-4 text-sm text-slate-600">Belum ada data. Jalankan sinkron Dapodik terlebih dahulu.</p>
                @endif
            </div>
        </div>
    @elseif ($tab === 'koneksi')
        <form wire:submit="simpanKoneksi" class="max-w-xl space-y-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <p class="text-sm text-slate-500">Alamat Web Service Dapodik di laptop operator. Server harus bisa menjangkau laptop ini di jaringan sekolah.</p>
            <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <div>
                    <label for="alamatIp" class="text-sm font-medium text-slate-700">Alamat IP</label>
                    <input id="alamatIp" type="text" wire:model="alamatIp" placeholder="192.168.1.10" class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                    @error('alamatIp') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="port" class="text-sm font-medium text-slate-700">Port</label>
                    <input id="port" type="text" inputmode="numeric" wire:model="port" class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                    @error('port') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label for="npsn" class="text-sm font-medium text-slate-700">NPSN</label>
                <input id="npsn" type="text" inputmode="numeric" wire:model="npsn" class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                @error('npsn') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="token" class="text-sm font-medium text-slate-700">Token Web Service</label>
                <input id="token" type="password" wire:model="token" autocomplete="new-password"
                    placeholder="{{ $this->adaToken ? 'Tersimpan. Kosongkan bila tidak diganti.' : 'Wajib diisi' }}"
                    class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                @error('token') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
            </div>

            @if ($hasilTes)
                <div @class([
                    'rounded-xl px-4 py-3 text-sm ring-1',
                    'bg-emerald-50 text-emerald-800 ring-emerald-200' => $hasilTes['berhasil'],
                    'bg-rose-50 text-rose-800 ring-rose-200' => ! $hasilTes['berhasil'],
                ]) role="status">{{ $hasilTes['pesan'] }}</div>
            @endif

            <div class="flex flex-wrap gap-2">
                <button type="submit" wire:loading.attr="disabled" wire:target="simpanKoneksi,tesKoneksi" class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="simpanKoneksi">Simpan</span><span wire:loading wire:target="simpanKoneksi">Menyimpan...</span>
                </button>
                <button type="button" wire:click="tesKoneksi" wire:loading.attr="disabled" wire:target="simpanKoneksi,tesKoneksi" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100 disabled:opacity-50">
                    <span wire:loading.remove wire:target="tesKoneksi">Tes koneksi</span><span wire:loading wire:target="tesKoneksi">Menghubungi Dapodik...</span>
                </button>
            </div>
        </form>
    @else
        <form wire:submit="simpanSemester" class="max-w-xl space-y-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            @if ($this->daftarSemester->isEmpty())
                <p class="text-sm text-slate-600">Belum ada semester. Jalankan sinkron Dapodik terlebih dahulu.</p>
            @else
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium text-slate-700">Pilih semester aktif</legend>
                    @foreach ($this->daftarSemester as $semester)
                        <label wire:key="semester-{{ $semester->semester_id }}" class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 ring-1 ring-slate-200 has-[:checked]:bg-utama-50 has-[:checked]:ring-utama-300">
                            <input type="radio" wire:model="semesterPilihan" value="{{ $semester->semester_id }}" class="size-4 text-utama-600 focus:ring-utama-500">
                            <span class="flex-1 text-sm text-slate-800">{{ $semester->tahun_ajaran }} {{ $semester->semester === 1 ? 'Ganjil' : 'Genap' }} <span class="text-slate-400">({{ $semester->semester_id }})</span></span>
                            @if ($semester->aktif)
                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">Aktif sekarang</span>
                            @endif
                        </label>
                    @endforeach
                    @error('semesterPilihan') <p class="text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                </fieldset>
                <p class="text-xs text-slate-500">Bila nanti sinkron semester yang lebih baru, semester itu otomatis menjadi aktif.</p>
                <button type="submit" wire:loading.attr="disabled" wire:target="simpanSemester" class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white hover:bg-utama-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="simpanSemester">Simpan</span><span wire:loading wire:target="simpanSemester">Menyimpan...</span>
                </button>
            @endif
        </form>
    @endif
</div>
