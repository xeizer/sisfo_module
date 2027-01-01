<?php

use App\Modules\Administrasi\Enums\IzinAdministrasi;
use App\Modules\Administrasi\Enums\JenisAgenda;
use App\Modules\Administrasi\Models\Kalender;
use App\Modules\Administrasi\Services\HariEfektif;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Kalender Akademik: agenda libur, ujian, dan kegiatan per bulan.
 * Semua pemilik akses Administrasi bisa melihat; mengubah butuh izin administrasi.kalender.kelola.
 */
new #[Layout('administrasi::layouts.app')] #[Title('Kalender Akademik')] class extends Component
{
    /** Bulan yang ditampilkan (Y-m). */
    #[Url]
    public string $bulan = '';

    public bool $formTerbuka = false;

    public ?int $idUbah = null;

    public string $judul = '';

    public string $jenis = 'libur';

    public string $mulai = '';

    public string $selesai = '';

    public string $keterangan = '';

    public function mount(): void
    {
        if ($this->bulanTampil() === null) {
            $this->bulan = CarbonImmutable::now(config('sisfo.zona_waktu'))->format('Y-m');
        }
    }

    public function geserBulan(int $arah): void
    {
        $this->bulan = $this->bulanTampil()->addMonthsNoOverflow($arah > 0 ? 1 : -1)->format('Y-m');
        unset($this->agenda, $this->ringkasan);
    }

    public function bukaTambah(?string $tanggal = null): void
    {
        $this->authorize(IzinAdministrasi::KelolaKalender->value);

        $this->resetValidation();
        $this->reset('idUbah', 'judul', 'keterangan');
        $this->jenis = JenisAgenda::Libur->value;
        $this->mulai = $this->selesai = $tanggal ?? $this->bulanTampil()->format('Y-m-d');
        $this->formTerbuka = true;
    }

    public function bukaUbah(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaKalender->value);

        $agenda = Kalender::query()->findOrFail($id);
        $this->resetValidation();
        $this->idUbah = $agenda->id;
        $this->judul = $agenda->judul;
        $this->jenis = $agenda->jenis->value;
        $this->mulai = $agenda->mulai->format('Y-m-d');
        $this->selesai = $agenda->selesai->format('Y-m-d');
        $this->keterangan = (string) $agenda->keterangan;
        $this->formTerbuka = true;
    }

    public function simpan(): void
    {
        $this->authorize(IzinAdministrasi::KelolaKalender->value);

        $data = $this->validate([
            'judul' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::enum(JenisAgenda::class)],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'keterangan' => ['nullable', 'string', 'max:300'],
        ], ['selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);

        $data['judul'] = trim($data['judul']);
        $data['keterangan'] = filled($data['keterangan']) ? trim($data['keterangan']) : null;

        if ($this->idUbah !== null) {
            Kalender::query()->findOrFail($this->idUbah)->update($data);
            $pesan = 'Agenda diperbarui.';
        } else {
            Kalender::query()->create($data);
            $pesan = 'Agenda ditambahkan.';
        }

        $this->formTerbuka = false;
        unset($this->agenda, $this->ringkasan);
        $this->dispatch('toast', pesan: $pesan);
    }

    public function hapus(int $id): void
    {
        $this->authorize(IzinAdministrasi::KelolaKalender->value);

        Kalender::query()->findOrFail($id)->delete();
        unset($this->agenda, $this->ringkasan);
        $this->dispatch('toast', pesan: 'Agenda dihapus.');
    }

    /**
     * Agenda yang bersinggungan dengan bulan tampil.
     *
     * @return Collection<int, Kalender>
     */
    #[Computed]
    public function agenda(): Collection
    {
        $bulan = $this->bulanTampil();

        return Kalender::query()->dalamRentang($bulan->startOfMonth(), $bulan->endOfMonth())->orderBy('mulai')->orderBy('id')->get();
    }

    /**
     * @return array{hariKerja: int, efektif: int, jumlah: array<string, int>}
     */
    #[Computed]
    public function ringkasan(): array
    {
        $bulan = $this->bulanTampil();
        $hariKerja = 0;
        foreach (CarbonPeriod::create($bulan->startOfMonth(), $bulan->endOfMonth()->startOfDay()) as $tanggal) {
            $hariKerja += $tanggal->isWeekday() ? 1 : 0;
        }

        $jumlah = [];
        foreach (JenisAgenda::cases() as $jenis) {
            $jumlah[$jenis->value] = $this->agenda->where('jenis', $jenis)->count();
        }

        return ['hariKerja' => $hariKerja, 'efektif' => count(app(HariEfektif::class)->dalamBulan($bulan)), 'jumlah' => $jumlah];
    }

    /**
     * Sel kalender (minggu dimulai Senin) beserta agenda yang mencakup tanggal itu.
     * Dicocokkan per tanggal (Y-m-d), bukan per jam, agar tidak meleset karena beda zona waktu WIB/UTC.
     *
     * @return list<array{tanggal: CarbonImmutable, diBulanIni: bool, agenda: Collection<int, Kalender>}>
     */
    public function sel(): array
    {
        $bulan = $this->bulanTampil();
        $sel = [];

        foreach (CarbonPeriod::create($bulan->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $bulan->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()) as $tanggal) {
            $hari = CarbonImmutable::instance($tanggal);
            $tanggalTeks = $hari->toDateString();
            $sel[] = [
                'tanggal' => $hari,
                'diBulanIni' => $hari->month === $bulan->month,
                'agenda' => $this->agenda->filter(fn (Kalender $a): bool => $a->mulai->toDateString() <= $tanggalTeks && $a->selesai->toDateString() >= $tanggalTeks),
            ];
        }

        return $sel;
    }

    public function bulanTampil(): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->bulan) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $this->bulan, config('sisfo.zona_waktu'));
    }
};
?>

@php
    $bulanTampil = $this->bulanTampil()->locale('id');
    $bolehKelola = auth()->user()->can(IzinAdministrasi::KelolaKalender->value);
    $kelasInput = 'mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-emerald-500 focus:outline-none';
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Kalender Akademik</h1>
            <p class="mt-1 text-sm text-slate-500">Sekolah Senin–Jumat. Hanya <b>Libur</b> yang mengurangi hari efektif dan dihapus dari kolom daftar hadir.</p>
        </div>
        @if ($bolehKelola)
            <button type="button" wire:click="bukaTambah" wire:loading.attr="disabled" wire:target="bukaTambah"
                class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50">+ Tambah agenda</button>
        @endif
    </div>

    <div class="grid gap-5 xl:grid-cols-[1fr_22rem]">
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <button type="button" wire:click="geserBulan(-1)" class="rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">‹ {{ $bulanTampil->subMonthNoOverflow()->translatedFormat('M') }}</button>
                <p class="font-bold text-slate-900" wire:loading.class="opacity-50" wire:target="geserBulan">{{ $bulanTampil->translatedFormat('F Y') }}</p>
                <button type="button" wire:click="geserBulan(1)" class="rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">{{ $bulanTampil->addMonthNoOverflow()->translatedFormat('M') }} ›</button>
            </div>
            <div class="overflow-x-auto">
                <div class="min-w-[42rem]">
                    <div class="grid grid-cols-7 bg-slate-50">
                        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $namaHari)
                            <div class="py-2 text-center text-xs font-bold uppercase tracking-wider text-slate-500">{{ $namaHari }}</div>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-7">
                        @foreach ($this->sel() as $sel)
                            @php
                                $libur = $sel['agenda']->contains(fn ($a) => $a->jenis === JenisAgenda::Libur);
                                $akhirPekan = $sel['tanggal']->isWeekend();
                            @endphp
                            <div wire:key="sel-{{ $sel['tanggal']->toDateString() }}" @class([
                                'min-h-24 p-1.5 ring-1 ring-slate-100',
                                'bg-slate-50 text-slate-300' => ! $sel['diBulanIni'],
                                'bg-slate-50 text-slate-400' => $sel['diBulanIni'] && $akhirPekan,
                                'bg-rose-50/60' => $sel['diBulanIni'] && ! $akhirPekan && $libur,
                                'bg-white' => $sel['diBulanIni'] && ! $akhirPekan && ! $libur,
                            ])>
                                <span class="text-xs font-semibold">{{ $sel['tanggal']->day }}</span>
                                @if ($sel['diBulanIni'])
                                    @foreach ($sel['agenda'] as $agenda)
                                        <button type="button" @if ($bolehKelola) wire:click="bukaUbah({{ $agenda->id }})" @else disabled @endif title="{{ $agenda->judul }}"
                                            class="mt-1 block w-full truncate rounded px-1.5 py-0.5 text-left text-[11px] font-semibold {{ $agenda->jenis->warna() }}">{{ $agenda->judul }}</button>
                                    @endforeach
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Ringkasan {{ $bulanTampil->translatedFormat('F Y') }}</p>
                <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ $this->ringkasan['efektif'] }} <span class="text-base font-semibold text-slate-500">hari efektif</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $this->ringkasan['hariKerja'] }} hari Senin–Jumat − {{ $this->ringkasan['hariKerja'] - $this->ringkasan['efektif'] }} hari libur</p>
                <div class="mt-3 flex flex-wrap gap-2 text-[11px] font-bold uppercase">
                    @foreach (JenisAgenda::cases() as $jenisAgenda)
                        <span class="rounded-full px-2 py-0.5 {{ $jenisAgenda->warna() }}">{{ $jenisAgenda->label() }} {{ $this->ringkasan['jumlah'][$jenisAgenda->value] }}</span>
                    @endforeach
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 text-sm shadow-sm ring-1 ring-slate-200/70">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Agenda bulan ini</p>
                <ul class="mt-1 divide-y divide-slate-100">
                    @forelse ($this->agenda as $agenda)
                        <li wire:key="agenda-{{ $agenda->id }}" class="py-2.5">
                            <div class="flex items-center gap-2">
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold uppercase {{ $agenda->jenis->warna() }}">{{ $agenda->jenis->label() }}</span>
                                <span class="text-xs text-slate-500">
                                    {{ $agenda->mulai->locale('id')->translatedFormat('j M Y') }}@if (! $agenda->mulai->equalTo($agenda->selesai)) – {{ $agenda->selesai->locale('id')->translatedFormat('j M Y') }}@endif
                                </span>
                            </div>
                            <p class="mt-1 font-medium text-slate-800">{{ $agenda->judul }}</p>
                            @if ($agenda->keterangan)
                                <p class="text-xs text-slate-500">{{ $agenda->keterangan }}</p>
                            @endif
                            @if ($bolehKelola)
                                <div class="mt-1 flex gap-3">
                                    <button type="button" wire:click="bukaUbah({{ $agenda->id }})" class="text-xs font-semibold text-emerald-700 hover:underline">Ubah</button>
                                    <button type="button" wire:loading.attr="disabled" wire:target="hapus({{ $agenda->id }})"
                                        x-on:click="$dispatch('konfirmasi', {
                                            judul: 'Hapus agenda?',
                                            pesan: @js('Agenda "'.$agenda->judul.'" dihapus dari kalender.'),
                                            tombol: 'Ya, hapus',
                                            bahaya: true,
                                            aksi: () => $wire.hapus({{ $agenda->id }}),
                                        })"
                                        class="text-xs font-semibold text-rose-700 hover:underline disabled:opacity-50">Hapus</button>
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="py-6 text-center text-xs text-slate-400">Belum ada agenda di bulan ini.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    @if ($formTerbuka)
        <div class="fixed inset-0 z-40 grid place-items-center bg-slate-900/40 p-4" wire:keydown.escape.window="$set('formTerbuka', false)">
            <form wire:submit="simpan" class="w-full max-w-lg space-y-4 rounded-2xl bg-white p-6 text-sm shadow-xl ring-1 ring-slate-200">
                <p class="text-base font-bold text-slate-900">{{ $idUbah ? 'Ubah agenda' : 'Tambah agenda' }}</p>
                <div>
                    <label for="judul-agenda" class="font-semibold text-slate-800">Judul</label>
                    <input id="judul-agenda" type="text" wire:model="judul" maxlength="150" class="{{ $kelasInput }}" autofocus>
                    @error('judul') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <fieldset>
                    <legend class="font-semibold text-slate-800">Jenis</legend>
                    <div class="mt-1 grid grid-cols-3 gap-2">
                        @foreach (JenisAgenda::cases() as $jenisAgenda)
                            <label wire:key="jenis-{{ $jenisAgenda->value }}" @class([
                                'cursor-pointer rounded-lg px-3 py-2 text-center ring-1',
                                $jenisAgenda->warna().' font-semibold ring-2 ring-current' => $jenis === $jenisAgenda->value,
                                'ring-slate-300 text-slate-600' => $jenis !== $jenisAgenda->value,
                            ])>
                                <input type="radio" wire:model.live="jenis" value="{{ $jenisAgenda->value }}" class="sr-only">{{ $jenisAgenda->label() }}
                            </label>
                        @endforeach
                    </div>
                    @error('jenis') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </fieldset>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="mulai-agenda" class="font-semibold text-slate-800">Mulai</label>
                        <input id="mulai-agenda" type="date" wire:model="mulai" class="{{ $kelasInput }}">
                        @error('mulai') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="selesai-agenda" class="font-semibold text-slate-800">Selesai</label>
                        <input id="selesai-agenda" type="date" wire:model="selesai" class="{{ $kelasInput }}">
                        @error('selesai') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-xs text-slate-500">Satu hari: isi Mulai dan Selesai dengan tanggal yang sama.</p>
                <div>
                    <label for="keterangan-agenda" class="font-semibold text-slate-800">Keterangan <span class="font-normal text-slate-400">(opsional)</span></label>
                    <textarea id="keterangan-agenda" wire:model="keterangan" maxlength="300" rows="2" class="{{ $kelasInput }}"></textarea>
                    @error('keterangan') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('formTerbuka', false)" class="rounded-lg px-4 py-2 font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="simpan">Simpan</span>
                        <span wire:loading wire:target="simpan">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
