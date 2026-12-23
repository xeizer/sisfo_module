{{--
    Satu item menu sidebar komponen sisfo.panel (di-include, bukan dipanggil sebagai komponen).
    $item: ['label', 'ikon'?, 'route'? (internal, pakai wire:navigate), 'url'? (modul lain), 'segera'?]
    $anak: true untuk item di dalam submenu/flyout (tanpa tooltip dan tidak ikut menciut).
--}}
@php
    $anak ??= false;
    // Halaman turunan (mis. admin.berita.tulis) ikut menandai menu induknya aktif.
    $aktif = isset($item['route']) && request()->routeIs($item['route'], $item['route'].'.*');
    $kelas = [
        'relative flex items-center gap-3 rounded-lg px-3 py-2 transition-colors',
        'bg-utama-50 font-semibold text-utama-700 before:absolute before:inset-y-1.5 before:left-0 before:w-1 before:rounded-r-full before:bg-utama-600' => $aktif,
        'cursor-not-allowed text-slate-400' => ! empty($item['segera']),
        'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => ! $aktif && empty($item['segera']),
        'py-1.5' => $anak,
    ];
@endphp
<div @unless ($anak) x-data="{ tip: false }" @mouseenter="tip = ciut && desktop()" @mouseleave="tip = false" @endunless>
    @if (! empty($item['segera']))
        <span x-ref="pemicu" @class($kelas) @unless ($anak) :class="{ 'lg:justify-center': ciut }" @endunless aria-disabled="true">
    @elseif (isset($item['route']))
        <a x-ref="pemicu" href="{{ route($item['route']) }}" wire:navigate @class($kelas) @unless ($anak) :class="{ 'lg:justify-center': ciut }" @endunless @if ($aktif) aria-current="page" @endif>
    @else
        <a x-ref="pemicu" href="{{ $item['url'] }}" @class($kelas) @unless ($anak) :class="{ 'lg:justify-center': ciut }" @endunless>
    @endif
            @isset($item['ikon'])
                <x-sisfo.ikon :nama="$item['ikon']" class="size-5 shrink-0" />
            @endisset
            <span class="flex-1 truncate" @unless ($anak) :class="{ 'lg:hidden': ciut }" @endunless>{{ $item['label'] }}</span>
            @if (! empty($item['segera']))
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-500" @unless ($anak) :class="{ 'lg:hidden': ciut }" @endunless>Segera</span>
            @endif
    @if (! empty($item['segera']))
        </span>
    @else
        </a>
    @endif

    @unless ($anak)
        {{-- Tooltip label saat sidebar diciutkan (desktop) --}}
        <div x-show="tip" x-cloak x-transition.opacity x-anchor.right.offset.12.fixed="$refs.pemicu"
            class="z-50 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white shadow-lg">
            {{ $item['label'] }}@if (! empty($item['segera'])) <span class="text-slate-400">· Segera</span>@endif
        </div>
    @endunless
</div>
