@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $tz = config('app.display_timezone');
    $waiting = $rows->sum('waiting');
@endphp
<x-layouts.app :title="__('طلبات التنبيه عند التوفر')" :subtitle="__('العملاء الذين طلبوا تنبيهًا حين يعود صنف نافد في المتجر الإلكتروني. التنبيه يُرسل تلقائيًا مرة واحدة حين تدخل كمية في مصدر مخزون المتجر.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتجر الإلكتروني') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <x-stat :label="__('عملاء ينتظرون')" :value="$waiting" :hint="__('طلبات لم يُرسل تنبيهها بعد')" />
        <x-stat :label="__('أصناف مطلوبة')" :value="$rows->where('waiting', '>', 0)->count()" :hint="__('نافدة وعليها طلبات')" />
        <x-stat :label="__('تنبيهات أُرسلت')" :value="$rows->sum('sent')" :hint="__('بعد عودة الصنف متوفرًا')" />
    </div>

    @if ($stores->count() > 1)
        <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2">
            <select name="store" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('المتجر') }}">
                <option value="">{{ __('كل المتاجر') }}</option>
                @foreach ($stores as $s)<option value="{{ $s->id }}" @selected($store?->id === $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الصنف') }}</th>@if ($stores->count() > 1)<th>{{ __('المتجر') }}</th>@endif<th class="text-end">{{ __('ينتظرون') }}</th><th class="text-end">{{ __('أُرسل لهم') }}</th><th>{{ __('آخر طلب') }}</th><th class="text-end">{{ __('المتاح الآن') }}</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td><div class="font-medium">{{ $r->name }}</div>@if ($r->variant)<div class="text-xs text-slate-500">{{ $r->variant }}</div>@endif</td>
                    @if ($stores->count() > 1)<td class="whitespace-nowrap">{{ $r->store->name }}</td>@endif
                    <td class="text-end tabular-nums">@if ($r->waiting)<span class="badge badge-warn">{{ $r->waiting }}</span>@else<span class="text-slate-400">0</span>@endif</td>
                    <td class="text-end tabular-nums">{{ $r->sent }}</td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $r->last_at?->timezone($tz)->format('Y-m-d H:i') }}</td>
                    <td class="text-end tabular-nums">@if ($r->available === null)<span class="text-slate-400">—</span>@elseif ($r->available > 0)<span class="badge badge-good">{{ $q($r->available) }}</span>@else<span class="badge badge-bad">{{ __('نافد') }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لا توجد طلبات تنبيه بعد. حين ينفد صنف يظهر لعملاء المتجر زر «نبّهني عند التوفر».') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
