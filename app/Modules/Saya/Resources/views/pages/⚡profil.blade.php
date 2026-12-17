<?php

use App\Models\User;
use App\Modules\Master\Models\Rombel;
use App\Modules\Master\Models\Semester;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Profil pengguna yang sedang login. Hanya menampilkan data milik sendiri; NIK tidak ditampilkan.
 */
new #[Layout('saya::layouts.app')] #[Title('Profil')] class extends Component
{
    #[Computed]
    public function user(): User
    {
        return auth()->user()->load(['gtk', 'siswa']);
    }

    #[Computed]
    public function semesterAktif(): ?Semester
    {
        return Semester::query()->where('aktif', true)->first();
    }

    /**
     * Rombel semester aktif: yang diikuti (siswa) atau yang diwalikan/dibina (GTK).
     *
     * @return Collection<int, Rombel>
     */
    #[Computed]
    public function rombel(): Collection
    {
        $semesterId = $this->semesterAktif?->semester_id;
        $user = $this->user;

        if ($semesterId === null) {
            return new Collection;
        }

        $query = match (true) {
            $user->siswa !== null => $user->siswa->rombel(),
            $user->gtk !== null => $user->gtk->rombel(),
            default => null,
        };

        return $query?->where('semester_id', $semesterId)->with('wali')->orderBy('jenis_rombel')->orderBy('nama')->get() ?? new Collection;
    }

    public function jenisAkun(): string
    {
        return match (true) {
            $this->user->isSuperAdmin() => 'Super-admin',
            $this->user->gtk !== null => 'Guru / Tenaga Kependidikan',
            $this->user->siswa !== null => 'Siswa',
            default => 'Akun umum',
        };
    }
};
?>

<div class="space-y-6">
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h1 class="text-lg font-semibold text-slate-900">Akun saya</h1>

        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-slate-500">Nama</dt>
                <dd class="font-medium text-slate-900">{{ $this->user->gtk?->nama_lengkap ?? $this->user->name }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Jenis akun</dt>
                <dd class="font-medium text-slate-900">{{ $this->jenisAkun() }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Username</dt>
                <dd class="font-medium text-slate-900">{{ $this->user->username ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Email</dt>
                <dd class="font-medium text-slate-900">{{ $this->user->email ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Terakhir masuk</dt>
                <dd class="font-medium text-slate-900">{{ $this->user->terakhir_login_at?->translatedFormat('d F Y H:i') ?? '-' }}</dd>
            </div>
        </dl>
    </section>

    @if ($this->user->gtk)
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-slate-900">Data kepegawaian</h2>
            <p class="mt-1 text-xs text-slate-500">Bersumber dari Dapodik. Bila ada yang keliru, perbaiki di Dapodik lalu minta admin melakukan sinkron.</p>

            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                @foreach ([
                    'NIP' => $this->user->gtk->nip,
                    'NUPTK' => $this->user->gtk->nuptk,
                    'Jenis PTK' => $this->user->gtk->jenis_ptk,
                    'Jabatan' => $this->user->gtk->jabatan_ptk,
                    'Status kepegawaian' => $this->user->gtk->status_kepegawaian,
                    'Pangkat/golongan' => $this->user->gtk->pangkat_golongan,
                ] as $label => $nilai)
                    <div>
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="font-medium text-slate-900">{{ $nilai ?? '-' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @if ($this->user->siswa)
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-slate-900">Data siswa</h2>
            <p class="mt-1 text-xs text-slate-500">Bersumber dari Dapodik. Bila ada yang keliru, hubungi operator sekolah.</p>

            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                @foreach ([
                    'NISN' => $this->user->siswa->nisn,
                    'NIPD' => $this->user->siswa->nipd,
                    'Tempat, tanggal lahir' => trim(($this->user->siswa->tempat_lahir ?? '').', '.($this->user->siswa->tanggal_lahir?->translatedFormat('d F Y') ?? ''), ', ') ?: null,
                ] as $label => $nilai)
                    <div>
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="font-medium text-slate-900">{{ $nilai ?? '-' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @if ($this->user->gtk || $this->user->siswa)
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-slate-900">
                {{ $this->user->siswa ? 'Kelas & ekstrakurikuler' : 'Rombel yang diwalikan / dibina' }}
                @if ($this->semesterAktif)
                    <span class="font-normal text-slate-500">· {{ $this->semesterAktif->tahun_ajaran }} {{ $this->semesterAktif->semester === 1 ? 'Ganjil' : 'Genap' }}</span>
                @endif
            </h2>

            @if ($this->rombel->isEmpty())
                <p class="mt-4 text-sm text-slate-500">Belum ada data rombel pada semester aktif.</p>
            @else
                <ul class="mt-4 divide-y divide-slate-100 text-sm">
                    @foreach ($this->rombel as $rombel)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="rombel-{{ $rombel->rombongan_belajar_id }}">
                            <span class="font-medium text-slate-900">{{ $rombel->nama_ekskul ?? $rombel->nama }}</span>
                            <span class="text-slate-500">
                                {{ $rombel->jenis_rombel === \App\Modules\Master\Models\Rombel::JENIS_EKSKUL ? 'Pembina' : 'Wali kelas' }}:
                                {{ $rombel->wali?->nama_lengkap ?? '-' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @else
        <p class="text-sm text-slate-500">Akun ini tidak terhubung ke data GTK maupun siswa.</p>
    @endif
</div>
