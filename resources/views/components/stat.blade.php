@props(['label', 'value', 'hint' => null, 'tone' => null, 'money' => false])
{{-- كارت إحصائية موحّد فوق الجداول --}}
<div {{ $attributes->merge(['class' => 'card !p-4']) }}>
    <div class="text-xs font-medium tracking-wide text-slate-500">{{ $label }}</div>
    <div @class([
        'mt-1 text-2xl font-bold tabular-nums',
        'text-emerald-600 dark:text-emerald-400' => $tone === 'good',
        'text-rose-600 dark:text-rose-400' => $tone === 'bad',
        'text-amber-600 dark:text-amber-400' => $tone === 'warn',
    ])><span dir="ltr">{{ $money ? number_format((float) $value, 2) : $value }}</span>@if ($money) <x-sar class="text-[0.75em] opacity-70" />@endif</div>
    @if ($hint)<div class="mt-0.5 text-xs text-slate-500">{{ $hint }}</div>@endif
</div>
