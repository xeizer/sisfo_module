<?php

use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\LogSync;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Models\Siswa;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Beranda Admin: sapaan dan ringkasan data Master (hanya dibaca).
 */
new #[Layout('admin::layouts.app')] #[Title('Beranda Admin')] class extends Component
{
    #[Computed]
    public function sekarang(): CarbonImmutable
    {
        return CarbonImmutable::now(config('sisfo.zona_waktu'));
    }

    #[Computed]
    public function sapaan(): string
    {
        $jam = $this->sekarang->hour;

        return match (true) {
            $jam >= 4 && $jam < 11 => 'Selamat pagi',
            $jam >= 11 && $jam < 15 => 'Selamat siang',
            $jam >= 15 && $jam < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }

    #[Computed]
    public function semesterAktif(): ?Semester
    {
        return Semester::query()->where('aktif', true)->first();
    }

    #[Computed]
    public function syncTerakhir(): ?LogSync
    {
        return LogSync::query()->latest('id')->first();
    }

    #[Computed]
    public function syncBerhasilTerakhir(): ?LogSync
    {
        return LogSync::query()->where('status', 'berhasil')->latest('id')->first();
    }

    /**
     * @return list<array{label: string, nilai: int, ikon: string, warna: string, perubahan: string}>
     */
    #[Computed]
    public function ringkasan(): array
    {
        $semesterId = $this->semesterAktif?->semester_id;

        return [
            [
                'label' => 'Siswa aktif',
                'nilai' => Siswa::yangAktif()->count(),
                'ikon' => 'academic-cap',
                'warna' => 'bg-utama-50 text-utama-600',
                'perubahan' => $this->keteranganPerubahan('siswa'),
            ],
            [
                'label' => 'GTK aktif',
                'nilai' => Gtk::yangAktif()->count(),
                'ikon' => 'users',
                'warna' => 'bg-emerald-50 text-emerald-600',
                'perubahan' => $this->keteranganPerubahan('gtk'),
            ],
            [
                'label' => 'Rombel semester aktif',
                'nilai' => $semesterId === null ? 0 : Rombel::yangAktif()->where('semester_id', $semesterId)->count(),
                'ikon' => 'rectangle-stack',
                'warna' => 'bg-amber-50 text-amber-600',
                'perubahan' => $this->keteranganPerubahan('rombel'),
            ],
        ];
    }

    /**
     * Keterangan perubahan data dari sinkron berhasil terakhir, misalnya "+12 baru · 3 dinonaktifkan".
     */
    private function keteranganPerubahan(string $tabel): string
    {
        $data = $this->syncBerhasilTerakhir?->ringkasan[$tabel] ?? null;

        if ($data === null) {
            return 'Belum ada data sinkron';
        }

        $bagian = array_filter([
            ($data['baru'] ?? 0) > 0 ? '+'.number_format($data['baru'], 0, ',', '.').' baru' : null,
            ($data['aktif_kembali'] ?? 0) > 0 ? number_format($data['aktif_kembali'], 0, ',', '.').' aktif kembali' : null,
            ($data['dinonaktifkan'] ?? 0) > 0 ? number_format($data['dinonaktifkan'], 0, ',', '.').' dinonaktifkan' : null,
        ]);

        return $bagian === []
            ? 'Tidak ada perubahan pada sinkron terakhir'
            : implode(' · ', $bagian).' pada sinkron terakhir';
    }
};
?>

<div class="space-y-6">
    <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-utama-600 to-utama-800 p-6 text-white shadow-sm sm:p-8">
        <div class="absolute -right-10 -top-10 size-48 rounded-full bg-white/10"></div>
        <div class="absolute -bottom-16 right-24 size-40 rounded-full bg-white/5"></div>
        <div class="relative">
            <p class="flex items-center gap-2 text-sm text-utama-100">
                <x-sisfo.ikon nama="calendar" class="size-4" />
                {{ $this->sekarang->translatedFormat('l, d F Y') }}
            </p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $this->sapaan }}, {{ auth()->user()->name }} 👋</h1>
            <p class="mt-1 text-sm text-utama-100">
                @if ($this->semesterAktif)
                    Semester aktif {{ $this->semesterAktif->tahun_ajaran }} {{ $this->semesterAktif->semester === 1 ? 'Ganjil' : 'Genap' }}
                @else
                    Belum ada semester aktif
                @endif
            </p>
        </div>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->ringkasan as $kartu)
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70" wire:key="kartu-{{ $loop->index }}">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">{{ $kartu['label'] }}</p>
                    <span class="flex size-10 items-center justify-center rounded-xl {{ $kartu['warna'] }}">
                        <x-sisfo.ikon :nama="$kartu['ikon']" />
                    </span>
                </div>
                <p class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900">{{ number_format($kartu['nilai'], 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $kartu['perubahan'] }}</p>
            </div>
        @endforeach

        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-slate-500">Sinkron Dapodik terakhir</p>
                <span class="flex size-10 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
                    <x-sisfo.ikon nama="arrow-path" />
                </span>
            </div>
            @if ($this->syncTerakhir)
                @php
                    $warnaStatus = match ($this->syncTerakhir->status) {
                        'berhasil' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                        'dibatalkan' => 'bg-amber-50 text-amber-700 ring-amber-200',
                        'gagal' => 'bg-rose-50 text-rose-700 ring-rose-200',
                        default => 'bg-slate-50 text-slate-700 ring-slate-200',
                    };
                @endphp
                <p class="mt-3">
                    <span class="rounded-full px-3 py-1 text-sm font-semibold ring-1 {{ $warnaStatus }}">{{ ucfirst($this->syncTerakhir->status) }}</span>
                </p>
                <p class="mt-3 text-xs text-slate-500">{{ $this->syncTerakhir->mulai_at->timezone(config('sisfo.zona_waktu'))->translatedFormat('d F Y, H:i T') }}</p>
            @else
                <p class="mt-3 text-sm font-medium text-slate-700">Belum pernah sinkron.</p>
            @endif
        </div>
    </div>
</div>
