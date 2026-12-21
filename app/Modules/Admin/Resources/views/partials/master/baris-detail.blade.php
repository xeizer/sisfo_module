{{--
    Satu baris label–nilai di panel detail Data Master.
    $label: string, $nilai: mixed (kosong ditampilkan "—").
--}}
<div class="grid grid-cols-3 gap-3 py-2">
    <dt class="text-slate-500">{{ $label }}</dt>
    <dd class="col-span-2 font-medium break-words text-slate-900">{{ filled($nilai) ? $nilai : '—' }}</dd>
</div>
