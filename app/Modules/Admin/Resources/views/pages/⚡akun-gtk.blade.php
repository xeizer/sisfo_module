<?php

use App\Models\User;
use App\Modules\Admin\Exceptions\AkunTidakBisaDibuat;
use App\Modules\Admin\Services\PembuatAkun;
use App\Modules\Master\Models\Gtk;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pembuatan akun GTK dari data Master: per orang atau semua sekaligus.
 */
new #[Layout('admin::layouts.app')] #[Title('Akun GTK')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: false)]
    public bool $belumPunya = false;

    /** @var array<string, string> email terpilih per ptk_id (untuk GTK yang punya dua email) */
    public array $emailPilihan = [];

    /** @var list<array{nama: string, username: string, password: string, peringatan: ?string}> */
    public array $hasil = [];


    public function mount(): void
    {
        $this->authorize('create', User::class);
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'belumPunya'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Gtk>
     */
    #[Computed]
    public function daftarGtk(): LengthAwarePaginator
    {
        $cari = trim($this->cari);

        return Gtk::query()
            ->yangAktif()
            ->when($cari !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('nama', "%{$cari}%", caseSensitive: false)
                ->orWhereLike('nip', "%{$cari}%", caseSensitive: false)))
            ->when($this->belumPunya, fn (Builder $query) => $query->whereNotIn('ptk_id', User::query()->select('ptk_id')->whereNotNull('ptk_id')))
            ->orderBy('nama')
            ->paginate(25);
    }

    /**
     * Username akun yang sudah ada, per ptk_id di halaman ini.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function akunAda(): array
    {
        return User::query()
            ->whereIn('ptk_id', $this->daftarGtk->pluck('ptk_id'))
            ->pluck('username', 'ptk_id')
            ->all();
    }

    /**
     * Pratinjau username untuk GTK yang belum punya akun.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function pratinjauUsername(): array
    {
        $pembuatAkun = app(PembuatAkun::class);
        $dipesan = [];

        foreach ($this->daftarGtk as $gtk) {
            if (! isset($this->akunAda[$gtk->ptk_id])) {
                $dipesan[$gtk->ptk_id] = $pembuatAkun->usernameUntukGtk($gtk, array_values($dipesan));
            }
        }

        return $dipesan;
    }

    #[Computed]
    public function jumlahBelumPunya(): int
    {
        return Gtk::query()->yangAktif()->whereNotIn('ptk_id', User::query()->select('ptk_id')->whereNotNull('ptk_id'))->count();
    }

    public function buatAkun(string $ptkId, PembuatAkun $pembuatAkun): void
    {
        $this->authorize('create', User::class);

        $gtk = Gtk::query()->yangAktif()->findOrFail($ptkId);

        $this->jalankan(fn (): array => [$pembuatAkun->buatUntukGtk($gtk, $this->emailPilihan[$ptkId] ?? null)]);
    }

    public function buatSemua(PembuatAkun $pembuatAkun): void
    {
        $this->authorize('create', User::class);

        $berhasil = $this->jalankan(fn (): array => $pembuatAkun->buatUntukSemuaGtk());

        if ($berhasil && $this->hasil === []) {
            $this->dispatch('toast', pesan: 'Semua GTK aktif sudah punya akun.', jenis: 'peringatan');
        }
    }

    public function tutupHasil(): void
    {
        $this->hasil = [];
    }

    /**
     * Jalankan pembuatan akun; kegagalan dikirim sebagai toast.
     *
     * @param  Closure(): list<array{nama: string, username: string, password: string, peringatan: ?string}>  $aksi
     */
    private function jalankan(Closure $aksi): bool
    {
        try {
            $this->hasil = $aksi();

            return true;
        } catch (AkunTidakBisaDibuat $e) {
            $this->dispatch('toast', pesan: $e->getMessage(), jenis: 'gagal');
        } catch (UniqueConstraintViolationException) {
            $this->dispatch('toast', pesan: 'Akun baru saja dibuat oleh admin lain. Muat ulang halaman lalu periksa kembali.', jenis: 'gagal');
        }

        return false;
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3 print:hidden">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Akun GTK</h1>
            <p class="mt-1 text-sm text-slate-500">Username memakai NIP. GTK tanpa NIP memakai nama tanpa gelar dan spasi.</p>
        </div>
        <button type="button"
            x-on:click="$dispatch('konfirmasi', {
                judul: 'Buat akun GTK?',
                pesan: 'Akun dibuat untuk GTK yang belum punya akun; GTK dengan dua email memakai email utama. Password awal tampil sekali setelah selesai.',
                tombol: 'Ya, buat akun',
                rincian: @js([['GTK', (string) $this->jumlahBelumPunya]]),
                aksi: () => $wire.buatSemua(),
            })"
            wire:loading.attr="disabled" wire:target="buatSemua" @disabled($this->jumlahBelumPunya === 0)
            class="rounded-xl bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700 disabled:cursor-not-allowed disabled:opacity-50">
            <span wire:loading.remove wire:target="buatSemua">Buat akun semua yang belum punya ({{ $this->jumlahBelumPunya }})</span>
            <span wire:loading wire:target="buatSemua">Membuat akun...</span>
        </button>
    </div>

    @if ($hasil !== [])
        @include('admin::partials.daftar-password', ['hasil' => $hasil])
    @endif


    <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 print:hidden">
        <label class="sr-only" for="cari">Cari GTK</label>
        <input id="cari" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama atau NIP..."
            class="min-w-60 flex-1 rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">
        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" wire:model.live="belumPunya" class="size-4 rounded border-slate-300 text-utama-600 focus:ring-utama-500">
            Hanya yang belum punya akun
        </label>
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70 print:hidden">
        <div wire:loading.flex wire:target="cari,belumPunya,gotoPage,nextPage,previousPage"
            class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if ($this->daftarGtk->isEmpty())
            <div class="px-6 py-16 text-center">
                <p class="font-semibold text-slate-800">{{ $cari !== '' || $belumPunya ? 'Tidak ada GTK yang cocok' : 'Belum ada data GTK' }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $cari !== '' || $belumPunya ? 'Coba ubah kata kunci atau filter.' : 'Jalankan sinkron Dapodik terlebih dahulu.' }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            <th scope="col" class="px-4 py-3">Username</th>
                            <th scope="col" class="px-4 py-3">Email</th>
                            <th scope="col" class="px-4 py-3 text-right">Akun</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->daftarGtk as $gtk)
                            @php $punyaAkun = isset($this->akunAda[$gtk->ptk_id]); @endphp
                            <tr wire:key="gtk-{{ $gtk->ptk_id }}" class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ $gtk->nama_lengkap }}</p>
                                    <p class="text-xs text-slate-500">{{ $gtk->jenis_ptk ?? 'GTK' }}{{ $gtk->nip ? ' · NIP '.$gtk->nip : ' · tanpa NIP' }}</p>
                                </td>
                                <td class="px-4 py-3 font-mono text-slate-700">
                                    @if ($punyaAkun)
                                        {{ $this->akunAda[$gtk->ptk_id] }}
                                    @else
                                        <span class="text-slate-500">{{ $this->pratinjauUsername[$gtk->ptk_id] }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    @if (! $punyaAkun && $gtk->email && $gtk->email_alternatif)
                                        <label class="sr-only" for="email-{{ $gtk->ptk_id }}">Email untuk {{ $gtk->nama }}</label>
                                        <select id="email-{{ $gtk->ptk_id }}" wire:model="emailPilihan.{{ $gtk->ptk_id }}"
                                            class="max-w-64 rounded-lg border-0 bg-slate-50 px-2 py-1.5 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
                                            <option value="{{ $gtk->email }}">{{ $gtk->email }}</option>
                                            <option value="{{ $gtk->email_alternatif }}">{{ $gtk->email_alternatif }}</option>
                                        </select>
                                    @else
                                        {{ $gtk->email ?? '—' }}
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($punyaAkun)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">Sudah punya</span>
                                    @else
                                        <button type="button" wire:click="buatAkun('{{ $gtk->ptk_id }}')"
                                            wire:loading.attr="disabled" wire:target="buatAkun('{{ $gtk->ptk_id }}')"
                                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50 disabled:opacity-50">
                                            <span wire:loading.remove wire:target="buatAkun('{{ $gtk->ptk_id }}')">Buat akun</span>
                                            <span wire:loading wire:target="buatAkun('{{ $gtk->ptk_id }}')">Membuat...</span>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->daftarGtk->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $this->daftarGtk->links() }}</div>
            @endif
        @endif
    </div>
</div>
