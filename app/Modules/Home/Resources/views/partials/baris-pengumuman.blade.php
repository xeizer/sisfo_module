{{-- Satu baris pengumuman (tanggal besar + judul). $item: Pengumuman yang sudah terbit. --}}
@php $tanggal = $item->terbit_pada->timezone(config('sisfo.zona_waktu')); @endphp
<li>
    <a href="{{ route('home.pengumuman.show', $item->slug) }}" class="flex gap-4 rounded-2xl p-4 hover:bg-slate-50">
        <div class="w-14 shrink-0 text-center">
            <p class="text-2xl font-extrabold leading-none text-utama-700">{{ $tanggal->format('j') }}</p>
            <p class="mt-1 text-xs font-semibold uppercase text-slate-500">{{ $tanggal->translatedFormat('M') }}</p>
        </div>
        <div class="min-w-0">
            @if ($item->penting || $item->lampiran)
                <div class="flex flex-wrap items-center gap-2">
                    @if ($item->penting)
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-800">Penting</span>
                    @endif
                    @if ($item->lampiran)
                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">Lampiran {{ $item->jenisLampiran() }}</span>
                    @endif
                </div>
            @endif
            <p class="mt-1 font-semibold text-slate-900">{{ $item->judul }}</p>
        </div>
    </a>
</li>
