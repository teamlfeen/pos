@props(['label', 'value', 'hint' => null, 'tone' => null, 'money' => false, 'icon' => null, 'href' => null])
{{-- كارت إحصائية موحّد: العنوان أعلى البطاقة والأيقونة بجانبه، ثم الرقم كبيرًا، ثم الملاحظة. وسهم للتفاصيل إن وُجد href. --}}
@php
    $icon ??= \App\Support\StatIcon::guess((string) $label, (bool) $money);
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'stat card @container group flex flex-col !p-4 @[14rem]:!p-5'.($href ? ' transition hover:border-slate-400 hover:shadow-sm dark:hover:border-slate-600' : '')]) }}>
    <div class="flex items-start justify-between gap-3">
        <span class="min-w-0 pt-1.5 text-sm font-semibold leading-5 text-slate-600 dark:text-slate-300">{{ $label }}</span>
        <span class="flex shrink-0 items-center gap-1.5">
            @if ($href)
                <span class="grid size-7 place-items-center rounded-full text-slate-400 transition group-hover:bg-slate-100 group-hover:text-slate-900 dark:group-hover:bg-slate-800 dark:group-hover:text-white"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>
            @endif
            <span @class([
                'grid size-9 place-items-center rounded-xl',
                'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' => ! in_array($tone, ['good', 'bad', 'warn'], true),
                'bg-emerald-50 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-400' => $tone === 'good',
                'bg-rose-50 text-rose-600 dark:bg-rose-950 dark:text-rose-400' => $tone === 'bad',
                'bg-amber-50 text-amber-600 dark:bg-amber-950 dark:text-amber-400' => $tone === 'warn',
            ])><x-icon :name="$icon" /></span>
        </span>
    </div>
    <span @class([
        'mt-2 @[16rem]:mt-3 block text-xl font-extrabold leading-tight tracking-tight tabular-nums @[12rem]:text-2xl @[18rem]:text-[1.75rem]',
        'whitespace-nowrap' => $money || is_numeric($value),
        'break-words' => ! $money && ! is_numeric($value),
        'text-slate-950 dark:text-white' => ! in_array($tone, ['good', 'bad', 'warn'], true),
        'text-emerald-600 dark:text-emerald-400' => $tone === 'good',
        'text-rose-600 dark:text-rose-400' => $tone === 'bad',
        'text-amber-600 dark:text-amber-400' => $tone === 'warn',
    ])><bdi dir="ltr">{{ $money ? number_format((float) str_replace(",", "", (string) $value), 2) : $value }}</bdi>@if ($money) <x-sar class="text-[0.6em] opacity-60" />@endif</span>
    @if ($hint)<span class="mt-1 block text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</span>@endif
    {{ $slot }}
</{{ $tag }}>
