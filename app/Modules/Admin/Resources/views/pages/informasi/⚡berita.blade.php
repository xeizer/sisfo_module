<?php

use App\Modules\Admin\Enums\IzinAdmin;
use App\Modules\Admin\Models\Berita;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar berita sekolah: cari, saring status, dan hapus. Menulis/mengubah di halaman form.
 */
new #[Layout('admin::layouts.app')] #[Title('Berita')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Berita>
     */
    #[Computed]
    public function berita(): LengthAwarePaginator
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);

        $cari = trim($this->cari);

        return Berita::query()
            ->with('penulis:id,name')
            ->when($cari !== '', fn (Builder $query) => $query->whereLike('judul', "%{$cari}%", caseSensitive: false))
            ->when($this->status === Berita::DRAF, fn (Builder $query) => $query->whereNull('terbit_pada'))
            ->when($this->status === Berita::TERJADWAL, fn (Builder $query) => $query->where('terbit_pada', '>', now()))
            ->when($this->status === Berita::TERBIT, fn (Builder $query) => $query->terbit())
            ->latest('updated_at')
            ->latest('id')
            ->paginate(15);
    }

    public function hapus(int $beritaId): void
    {
        $this->authorize(IzinAdmin::KelolaBerita->value);

        $berita = Berita::query()->findOrFail($beritaId);

        if (filled($berita->foto_sampul)) {
            Storage::disk('public')->delete($berita->foto_sampul);
        }

        $berita->delete();

        $this->dispatch('toast', pesan: "Berita \"{$berita->judul}\" dihapus.");
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Berita</h1>
            <p class="mt-1 text-sm text-slate-500">Berita yang terbit tampil di halaman publik sekolah dan bagian Kabar Sekolah di beranda.</p>
        </div>
        <a href="{{ route('admin.berita.tulis') }}" wire:navigate class="rounded-lg bg-utama-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-utama-700">Tulis berita</a>
    </div>

    <div class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/70 md:grid-cols-[1fr_auto]">
        <label class="sr-only" for="cari">Cari berita</label>
        <input id="cari" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari judul berita..."
            class="w-full rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:bg-white focus:ring-2 focus:ring-utama-500 focus:outline-none">

        <label class="sr-only" for="status">Status</label>
        <select id="status" wire:model.live="status" class="rounded-lg border-0 bg-slate-50 px-3 py-2 text-sm ring-1 ring-slate-200 focus:ring-2 focus:ring-utama-500 focus:outline-none">
            <option value="">Semua status</option>
            <option value="{{ Berita::DRAF }}">Draf</option>
            <option value="{{ Berita::TERJADWAL }}">Terjadwal</option>
            <option value="{{ Berita::TERBIT }}">Terbit</option>
        </select>
    </div>

    <div class="relative overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/70">
        <div wire:loading.flex wire:target="cari,status,gotoPage,nextPage,previousPage"
            class="absolute inset-0 z-10 items-center justify-center bg-white/60 text-sm font-medium text-slate-600">Memuat...</div>

        @if ($this->berita->isEmpty())
            <div class="px-6 py-16 text-center">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                    <x-sisfo.ikon nama="newspaper" class="size-6" />
                </span>
                @if ($cari !== '' || $status !== '')
                    <p class="mt-3 font-semibold text-slate-800">Tidak ada berita yang cocok</p>
                    <p class="mt-1 text-sm text-slate-500">Coba ubah kata kunci atau status.</p>
                @else
                    <p class="mt-3 font-semibold text-slate-800">Belum ada berita</p>
                    <p class="mt-1 text-sm text-slate-500">Berita pertama akan muncul di sini setelah ditulis.</p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Judul</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Terbit</th>
                            <th scope="col" class="px-4 py-3">Penulis</th>
                            <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($this->berita as $item)
                            @php $statusBerita = $item->status(); @endphp
                            <tr wire:key="berita-{{ $item->id }}" class="hover:bg-slate-50/60">
                                <td class="max-w-md px-4 py-3">
                                    <p class="truncate font-semibold text-slate-900">{{ $item->judul }}</p>
                                    @if ($statusBerita === Berita::TERBIT)
                                        <a href="{{ route('home.berita.show', $item->slug) }}" target="_blank" rel="noopener" class="text-xs text-utama-700 hover:underline">Lihat di halaman publik ↗</a>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span @class([
                                        'rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1',
                                        'bg-slate-100 text-slate-600 ring-slate-200' => $statusBerita === Berita::DRAF,
                                        'bg-sky-50 text-sky-700 ring-sky-200' => $statusBerita === Berita::TERJADWAL,
                                        'bg-emerald-50 text-emerald-700 ring-emerald-200' => $statusBerita === Berita::TERBIT,
                                    ])>{{ ucfirst($statusBerita) }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">
                                    {{ $item->terbit_pada?->timezone(config('sisfo.zona_waktu'))->translatedFormat('d M Y, H:i') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-slate-500">{{ $item->penulis?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <div class="inline-flex gap-1">
                                        <a href="{{ route('admin.berita.ubah', $item) }}" wire:navigate class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-utama-700 ring-1 ring-utama-200 hover:bg-utama-50">Ubah</a>
                                        <button type="button"
                                            x-on:click="$dispatch('konfirmasi', {
                                                judul: 'Hapus berita?',
                                                pesan: @js('"'.$item->judul.'" dihapus. Foto sampulnya ikut dihapus dan tidak bisa dikembalikan.'),
                                                tombol: 'Ya, hapus',
                                                bahaya: true,
                                                aksi: () => $wire.hapus({{ $item->id }}),
                                            })"
                                            wire:loading.attr="disabled" wire:target="hapus({{ $item->id }})"
                                            class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50 disabled:opacity-50">
                                            <span wire:loading.remove wire:target="hapus({{ $item->id }})">Hapus</span>
                                            <span wire:loading wire:target="hapus({{ $item->id }})">Menghapus...</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->berita->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">
                    {{ $this->berita->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
