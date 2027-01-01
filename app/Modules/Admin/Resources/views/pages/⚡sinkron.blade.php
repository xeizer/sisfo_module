<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Master\Exceptions\DapodikException;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\LogSync;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Services\SinkronDapodik;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Sinkron Dapodik dari web: jalankan sinkron dan lihat riwayatnya.
 * Proses sinkron berjalan langsung di request ini (sekitar 20-60 detik).
 */
new #[Layout('admin::layouts.app')] #[Title('Sinkron Dapodik')] class extends Component
{
    use WithPagination;

    /** Log berstatus "berjalan" lebih lama dari ini dianggap terhenti. */
    private const int MENIT_TERHENTI = 15;

    public string $semester = '';

    /** @var array<string, array<string, int>>|null */
    public ?array $ringkasan = null;

    public ?string $pesanBatal = null;

    public function mount(): void
    {
        $this->authorize(IzinAdmin::SinkronDapodik->value);

        $this->semester = (string) Semester::query()->where('aktif', true)->value('semester_id');
    }

    #[Computed]
    public function koneksi(): ?KoneksiDapodik
    {
        return KoneksiDapodik::query()->first(['id', 'alamat_ip', 'port', 'npsn']);
    }

    /**
     * @return LengthAwarePaginator<int, LogSync>
     */
    #[Computed]
    public function riwayat(): LengthAwarePaginator
    {
        return LogSync::query()->with('user:id,name,super_admin_slot')->latest('id')->paginate(20);
    }

    public function mulai(SinkronDapodik $sinkron): void
    {
        $this->jalankan($sinkron, paksa: false);
    }

    public function paksa(SinkronDapodik $sinkron): void
    {
        $this->jalankan($sinkron, paksa: true);
    }

    /**
     * Status dan pelaku per log di halaman ini (super-admin ditampilkan sebagai "Admin sistem").
     *
     * @return array<int, array{status: string, pelaku: string}>
     */
    #[Computed]
    public function keteranganRiwayat(): array
    {
        return collect($this->riwayat->items())
            ->mapWithKeys(fn (LogSync $log): array => [$log->id => ['status' => $this->statusLog($log), 'pelaku' => $this->pelaku($log)]])
            ->all();
    }

    private function statusLog(LogSync $log): string
    {
        return $log->status === 'berjalan' && $log->mulai_at->lt(now()->subMinutes(self::MENIT_TERHENTI))
            ? 'terhenti'
            : $log->status;
    }

    private function pelaku(LogSync $log): string
    {
        return match (true) {
            $log->user_id === null => 'Terminal (artisan)',
            $log->user === null => 'Akun terhapus',
            $log->user->isSuperAdmin() => 'Admin sistem',
            default => $log->user->name,
        };
    }

    private function jalankan(SinkronDapodik $sinkron, bool $paksa): void
    {
        $this->authorize(IzinAdmin::SinkronDapodik->value);
        $this->reset('ringkasan', 'pesanBatal');

        $this->validate(
            ['semester' => ['required', 'regex:/^\d{4}[12]$/']],
            ['semester.regex' => 'Kode semester terdiri dari tahun dan angka 1 (ganjil) atau 2 (genap), misalnya 20261.'],
            ['semester' => 'kode semester'],
        );

        set_time_limit(300);

        try {
            $this->ringkasan = $sinkron->jalankan($this->semester, auth()->id(), $paksa);
        } catch (DapodikException $e) {
            // Pembatalan oleh rem pengaman tetap panel di halaman karena memuat tombol "Tetap jalankan".
            if ($e->dibatalkan) {
                $this->pesanBatal = $e->getMessage();
            } else {
                $this->dispatch('toast', pesan: 'Sinkron gagal: '.$e->getMessage(), jenis: 'gagal');
            }
        }

        $this->resetPage();
        unset($this->riwayat, $this->keteranganRiwayat);
    }
};
?>

<div class="space-y-5">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Sinkron Dapodik</h1>
        <p class="mt-1 text-sm text-slate-500">Ambil data sekolah, GTK, rombel, dan siswa dari Dapodik. Data login dan isian lokal tidak disentuh.</p>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <h2 class="font-bold text-slate-900">Koneksi</h2>
            @if ($this->koneksi)
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-xs text-slate-500">Alamat</dt><dd class="font-mono text-slate-800">{{ $this->koneksi->alamat_ip }}:{{ $this->koneksi->port }}</dd></div>
                    <div><dt class="text-xs text-slate-500">NPSN</dt><dd class="font-mono text-slate-800">{{ $this->koneksi->npsn }}</dd></div>
                </dl>
            @else
                <p class="mt-3 text-sm text-rose-700">Koneksi Dapodik belum diatur.</p>
            @endif
            @can(IzinAdmin::KelolaPengaturan->value)
                <a href="{{ route('admin.pengaturan', ['tab' => 'koneksi']) }}" wire:navigate class="mt-3 inline-block text-sm font-semibold text-utama-700 hover:underline">Atur koneksi →</a>
            @endcan
        </div>

        <form x-on:submit.prevent="$dispatch('konfirmasi', {
            judul: 'Mulai sinkron Dapodik?',
            pesan: 'Data master semester ini diperbarui dari Dapodik. Proses bisa sampai 1 menit; jangan tutup halaman.',
            tombol: 'Ya, mulai sinkron',
            aksi: () => $wire.mulai(),
        })" class="space-y-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70 lg:col-span-2">
            <h2 class="font-bold text-slate-900">Jalankan sinkron</h2>
            <div class="max-w-xs">
                <label for="semester" class="text-sm font-medium text-slate-700">Kode semester</label>
                <input id="semester" type="text" inputmode="numeric" maxlength="5" wire:model="semester" placeholder="20261"
                    class="mt-1 w-full rounded-lg border-0 bg-slate-50 px-3 py-2 font-mono text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
                @error('semester') <p class="mt-1 text-xs text-rose-600" role="alert">{{ $message }}</p> @enderror
                <p class="mt-1 text-xs text-slate-500">Tahun ajaran + 1 (ganjil) atau 2 (genap). Contoh 20261 = 2026/2027 Ganjil.</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit"
                    wire:loading.attr="disabled" wire:target="mulai,paksa" @disabled(! $this->koneksi)
                    class="rounded-xl bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <span wire:loading.remove wire:target="mulai">Mulai sinkron</span>
                    <span wire:loading wire:target="mulai">Menyinkronkan...</span>
                </button>
                <p wire:loading wire:target="mulai,paksa" class="text-sm text-slate-600" role="status">Mengambil data dari Dapodik, bisa sampai 1 menit. Jangan tutup halaman ini.</p>
            </div>

            @if ($ringkasan)
                <div class="rounded-xl bg-emerald-50 p-4 ring-1 ring-emerald-200" role="status">
                    <p class="mb-2 text-sm font-semibold text-emerald-800">Sinkron selesai.</p>
                    <div class="rounded-lg bg-white px-3 ring-1 ring-emerald-100">@include('admin::partials.ringkasan-sinkron', ['ringkasan' => $ringkasan])</div>
                </div>
            @endif


            @if ($pesanBatal)
                <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200" role="alert">
                    <p class="font-semibold">Sinkron dibatalkan oleh rem pengaman</p>
                    <p class="mt-1">{{ $pesanBatal }}</p>
                    <p class="mt-2 text-xs">Periksa dulu data di Dapodik. Jalankan paksa hanya bila penurunan data memang benar (misalnya kelulusan).</p>
                    <button type="button"
                        x-on:click="$dispatch('konfirmasi', {
                            judul: 'Abaikan rem pengaman?',
                            pesan: 'Data yang tidak ada di Dapodik akan dinonaktifkan. Lanjutkan hanya bila penurunan data memang benar, misalnya kelulusan.',
                            tombol: 'Ya, jalankan paksa',
                            bahaya: true,
                            aksi: () => $wire.paksa(),
                        })"
                        wire:loading.attr="disabled" wire:target="mulai,paksa"
                        class="mt-3 rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="paksa">Tetap jalankan (abaikan rem pengaman)</span>
                        <span wire:loading wire:target="paksa">Menyinkronkan...</span>
                    </button>
                </div>
            @endif
        </form>
    </div>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <h2 class="border-b border-slate-100 px-5 py-4 font-bold text-slate-900">Riwayat sinkron</h2>
        @if ($this->riwayat->isEmpty())
            <p class="px-5 py-12 text-center text-sm text-slate-500">Belum pernah sinkron.</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($this->riwayat as $log)
                    @php
                        $status = $this->keteranganRiwayat[$log->id]['status'];
                        $warna = match ($status) {
                            'berhasil' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                            'dibatalkan' => 'bg-amber-50 text-amber-700 ring-amber-200',
                            'gagal', 'terhenti' => 'bg-rose-50 text-rose-700 ring-rose-200',
                            default => 'bg-sky-50 text-sky-700 ring-sky-200',
                        };
                    @endphp
                    <li wire:key="log-{{ $log->id }}" x-data="{ buka: false }" class="px-5 py-3">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $warna }}">{{ ucfirst($status) }}</span>
                            <span class="text-slate-800">{{ $log->mulai_at->timezone(config('sisfo.zona_waktu'))->translatedFormat('d M Y, H:i T') }}</span>
                            <span class="text-slate-500">{{ $log->selesai_at ? $log->mulai_at->diffInSeconds($log->selesai_at, true) >= 60 ? round($log->mulai_at->diffInMinutes($log->selesai_at, true), 1).' menit' : (int) $log->mulai_at->diffInSeconds($log->selesai_at, true).' detik' : '—' }}</span>
                            <span class="text-slate-500">oleh {{ $this->keteranganRiwayat[$log->id]['pelaku'] }}</span>
                            @if ($log->ringkasan || $log->pesan_error)
                                <button type="button" @click="buka = ! buka" :aria-expanded="buka" class="ml-auto text-xs font-semibold text-utama-700 hover:underline">
                                    <span x-show="! buka">Lihat detail</span><span x-show="buka" x-cloak>Tutup</span>
                                </button>
                            @endif
                        </div>
                        <div x-show="buka" x-collapse x-cloak class="mt-3">
                            @if ($log->pesan_error)
                                <p class="text-sm text-rose-700">{{ $log->pesan_error }}</p>
                            @endif
                            @if ($log->ringkasan)
                                @include('admin::partials.ringkasan-sinkron', ['ringkasan' => $log->ringkasan])
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($this->riwayat->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $this->riwayat->links() }}</div>
            @endif
        @endif
    </div>
</div>
