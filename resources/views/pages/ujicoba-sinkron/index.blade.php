<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Alat uji coba sementara untuk melihat respons mentah Web Service Dapodik.
 * Hanya terdaftar di environment local. Hapus folder ini setelah sync final siap.
 */
new #[Layout('pages.ujicoba-sinkron.layout')] #[Title('Uji Coba Sinkron Dapodik')] class extends Component
{
    /** Batas ukuran pratinjau yang ditampilkan di layar (byte). */
    private const BATAS_PRATINJAU = 100_000;

    public string $alamatIp = '';

    public string $port = '';

    public string $npsn = '';

    public string $token = '';

    public string $semesterId = '';

    public string $endpoint = 'getSekolah';

    public string $parameterTambahan = '';

    /**
     * Ringkasan hasil permintaan terakhir.
     *
     * @var array{url: string, status: int, durasi_ms: int, ukuran: int, json: bool, struktur: array<string, string>, pratinjau: string, terpotong: bool, file: string}|null
     */
    public ?array $hasil = null;

    public ?string $pesanGagal = null;

    /**
     * Daftar endpoint yang umum dipakai, sebagai saran di form.
     *
     * @return array<int, string>
     */
    public function saranEndpoint(): array
    {
        return ['getSekolah', 'getGtk', 'getRombonganBelajar', 'getPesertaDidik', 'getPengguna'];
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'alamatIp' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'npsn' => ['required', 'digits:8'],
            'token' => ['required', 'string', 'max:255'],
            'semesterId' => ['nullable', 'digits:5'],
            'endpoint' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z]+$/'],
            'parameterTambahan' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'alamatIp' => 'alamat IP',
            'port' => 'port',
            'npsn' => 'NPSN',
            'token' => 'token',
            'semesterId' => 'semester ID',
            'endpoint' => 'endpoint',
            'parameterTambahan' => 'parameter tambahan',
        ];
    }

    /**
     * Kirim permintaan ke Web Service Dapodik, lalu tampilkan dan simpan respons mentahnya.
     */
    public function kirim(): void
    {
        $this->reset('hasil', 'pesanGagal');

        $this->validate();

        $url = "http://{$this->alamatIp}:{$this->port}/WebService/{$this->endpoint}";
        $query = $this->susunQuery();

        $mulai = hrtime(true);

        try {
            $response = Http::withToken($this->token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(60)
                ->get($url, $query);
        } catch (ConnectionException) {
            $this->pesanGagal = 'Tidak bisa terhubung ke Dapodik. Pastikan laptop operator menyala, Dapodik berjalan, serta alamat IP dan port benar.';

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->pesanGagal = 'Terjadi kesalahan saat menghubungi Dapodik. Detailnya tercatat di log aplikasi.';

            return;
        }

        $durasiMs = (int) round((hrtime(true) - $mulai) / 1_000_000);
        $body = $response->body();
        $data = json_decode($body, true);
        $isJson = json_last_error() === JSON_ERROR_NONE;

        $isi = $isJson
            ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $body;

        $file = 'ujicoba-sinkron/'.$this->endpoint.'-'.now()->format('Ymd-His').($isJson ? '.json' : '.txt');
        Storage::disk('local')->put($file, $isi);

        $this->hasil = [
            'url' => $url.'?'.http_build_query($query),
            'status' => $response->status(),
            'durasi_ms' => $durasiMs,
            'ukuran' => strlen($body),
            'json' => $isJson,
            'struktur' => $isJson && is_array($data) ? $this->ringkasStruktur($data) : [],
            'pratinjau' => mb_strcut($isi, 0, self::BATAS_PRATINJAU),
            'terpotong' => strlen($isi) > self::BATAS_PRATINJAU,
            'file' => Storage::disk('local')->path($file),
        ];
    }

    /**
     * Susun query string seperti kode lama: npsn, semester_id (jika diisi), lalu parameter tambahan.
     *
     * @return array<string, mixed>
     */
    private function susunQuery(): array
    {
        $query = ['npsn' => $this->npsn];

        if ($this->semesterId !== '') {
            $query['semester_id'] = $this->semesterId;
        }

        if ($this->parameterTambahan !== '') {
            parse_str(ltrim($this->parameterTambahan, '&?'), $tambahan);
            $query = array_merge($query, $tambahan);
        }

        return $query;
    }

    /**
     * Ringkas kunci level atas respons JSON beserta tipenya, untuk membantu membaca struktur.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, string>
     */
    private function ringkasStruktur(array $data): array
    {
        $ringkasan = [];

        foreach ($data as $kunci => $nilai) {
            $ringkasan[(string) $kunci] = match (true) {
                is_array($nilai) && array_is_list($nilai) => 'list ('.count($nilai).' item)',
                is_array($nilai) => 'objek ('.count($nilai).' kunci)',
                is_null($nilai) => 'null',
                default => get_debug_type($nilai).': '.mb_strimwidth((string) $nilai, 0, 60, '…'),
            };

            if (count($ringkasan) >= 30) {
                break;
            }
        }

        return $ringkasan;
    }
};
?>

<div class="mx-auto max-w-5xl space-y-6 p-6">
    <header>
        <h1 class="text-2xl font-semibold">Uji Coba Sinkron Dapodik</h1>
        <p class="text-sm text-slate-600">
            Alat sementara untuk melihat respons mentah Web Service Dapodik. Tidak ada data yang disimpan ke database.
            Respons lengkap disimpan ke <code>storage/app/private/ujicoba-sinkron/</code>.
        </p>
    </header>

    <form wire:submit="kirim" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="alamatIp" class="block text-sm font-medium">Alamat IP Dapodik</label>
                <input id="alamatIp" type="text" wire:model="alamatIp" placeholder="mis. 192.168.1.10"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                @error('alamatIp') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="port" class="block text-sm font-medium">Port</label>
                <input id="port" type="text" inputmode="numeric" wire:model="port" placeholder="port Web Service"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                @error('port') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="npsn" class="block text-sm font-medium">NPSN</label>
                <input id="npsn" type="text" inputmode="numeric" wire:model="npsn"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                @error('npsn') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="token" class="block text-sm font-medium">Token</label>
                <input id="token" type="password" autocomplete="off" wire:model="token"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                @error('token') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="semesterId" class="block text-sm font-medium">Semester ID <span class="text-slate-500">(opsional)</span></label>
                <input id="semesterId" type="text" inputmode="numeric" wire:model="semesterId" placeholder="mis. 20251"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                @error('semesterId') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="endpoint" class="block text-sm font-medium">Endpoint</label>
                <input id="endpoint" type="text" list="daftar-endpoint" wire:model="endpoint"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                <datalist id="daftar-endpoint">
                    @foreach ($this->saranEndpoint() as $saran)
                        <option value="{{ $saran }}" wire:key="endpoint-{{ $saran }}"></option>
                    @endforeach
                </datalist>
                @error('endpoint') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="parameterTambahan" class="block text-sm font-medium">Parameter tambahan <span class="text-slate-500">(opsional)</span></label>
                <input id="parameterTambahan" type="text" wire:model="parameterTambahan" placeholder="mis. &amp;kunci=nilai"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:outline-2 focus:outline-blue-500">
                @error('parameterTambahan') <p role="alert" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <button type="submit" wire:loading.attr="disabled" wire:target="kirim"
                class="rounded bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700 focus:outline-2 focus:outline-offset-2 focus:outline-blue-500 disabled:cursor-not-allowed disabled:opacity-60">
            <span wire:loading.remove wire:target="kirim">Kirim ke Dapodik</span>
            <span wire:loading wire:target="kirim">Mengirim… (maks. 60 detik)</span>
        </button>
    </form>

    <section aria-live="polite" class="space-y-4">
        <div wire:loading wire:target="kirim" class="rounded-lg bg-blue-50 p-4 text-sm text-blue-800">
            Menunggu respons dari Dapodik…
        </div>

        <div wire:loading.remove wire:target="kirim">
            @if ($pesanGagal)
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    {{ $pesanGagal }}
                </div>
            @elseif ($hasil)
                <div class="space-y-4">
                    <div @class([
                        'rounded-lg border p-4 text-sm',
                        'border-green-200 bg-green-50 text-green-800' => $hasil['status'] >= 200 && $hasil['status'] < 300,
                        'border-amber-200 bg-amber-50 text-amber-800' => $hasil['status'] < 200 || $hasil['status'] >= 300,
                    ])>
                        <p class="font-medium">
                            @if ($hasil['status'] >= 200 && $hasil['status'] < 300)
                                Berhasil menerima respons dari Dapodik.
                            @else
                                Dapodik merespons dengan status {{ $hasil['status'] }}. Periksa token, NPSN, atau endpoint.
                            @endif
                        </p>
                        <dl class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-[auto_1fr]">
                            <dt>Status HTTP</dt><dd>{{ $hasil['status'] }}</dd>
                            <dt>Durasi</dt><dd>{{ number_format($hasil['durasi_ms']) }} ms</dd>
                            <dt>Ukuran</dt><dd>{{ number_format($hasil['ukuran']) }} byte</dd>
                            <dt>Format</dt><dd>{{ $hasil['json'] ? 'JSON' : 'Bukan JSON' }}</dd>
                            <dt>URL</dt><dd class="break-all font-mono text-xs">{{ $hasil['url'] }}</dd>
                            <dt>Disimpan ke</dt><dd class="break-all font-mono text-xs">{{ $hasil['file'] }}</dd>
                        </dl>
                    </div>

                    @if ($hasil['struktur'])
                        <div class="rounded-lg bg-white p-4 shadow-sm">
                            <h2 class="font-semibold">Struktur level atas</h2>
                            <table class="mt-2 w-full text-left text-sm">
                                <tbody>
                                    @foreach ($hasil['struktur'] as $kunci => $tipe)
                                        <tr wire:key="struktur-{{ $kunci }}" class="border-t border-slate-100">
                                            <td class="py-1 pr-4 font-mono">{{ $kunci }}</td>
                                            <td class="py-1 text-slate-600">{{ $tipe }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <h2 class="font-semibold">Isi respons</h2>
                        @if ($hasil['terpotong'])
                            <p class="mt-1 text-sm text-amber-700">
                                Respons terlalu besar, hanya sekitar 100 KB pertama yang ditampilkan. Isi lengkap ada di file yang disimpan.
                            </p>
                        @endif
                        <pre class="mt-2 max-h-[32rem] overflow-auto rounded bg-slate-900 p-4 text-xs text-slate-100">{{ $hasil['pratinjau'] }}</pre>
                    </div>
                </div>
            @else
                <div class="rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
                    Belum ada permintaan. Isi form di atas lalu tekan "Kirim ke Dapodik".
                </div>
            @endif
        </div>
    </section>
</div>
