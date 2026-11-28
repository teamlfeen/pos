@props(['label', 'value', 'hint' => null, 'tone' => null, 'money' => false, 'icon' => null, 'href' => null])
{{-- كارت إحصائية موحّد: أيقونة في مربع، والرقم كبير، والعنوان تحته، وسهم للتفاصيل إن وُجد href --}}
@php
    $icon ??= \App\Support\StatIcon::guess((string) $label, (bool) $money);
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'stat card group flex items-center gap-3 !p-4'.($href ? ' transition hover:border-slate-400 dark:hover:border-slate-600' : '')]) }}>
    <span @class([
        'grid size-11 shrink-0 place-items-center rounded-xl',
        'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' => ! in_array($tone, ['good', 'bad', 'warn'], true),
        'bg-emerald-50 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-400' => $tone === 'good',
        'bg-rose-50 text-rose-600 dark:bg-rose-950 dark:text-rose-400' => $tone === 'bad',
        'bg-amber-50 text-amber-600 dark:bg-amber-950 dark:text-amber-400' => $tone === 'warn',
    ])><x-icon :name="$icon" /></span>
    <div class="min-w-0 flex-1">
        <span @class([
            'block text-2xl font-bold leading-tight tracking-tight tabular-nums',
            'text-emerald-600 dark:text-emerald-400' => $tone === 'good',
            'text-rose-600 dark:text-rose-400' => $tone === 'bad',
            'text-amber-600 dark:text-amber-400' => $tone === 'warn',
        ])><bdi dir="ltr">{{ $money ? number_format((float) $value, 2) : $value }}</bdi>@if ($money) <x-sar class="text-[0.7em] opacity-60" />@endif</span>
        <span class="mt-0.5 block text-xs font-medium text-slate-500">{{ $label }}</span>
        @if ($hint)<span class="mt-0.5 block text-[11px] text-slate-400">{{ $hint }}</span>@endif
        {{ $slot }}
    </div>
    @if ($href)
        <span class="grid size-8 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-400 transition group-hover:border-slate-400 group-hover:text-slate-900 dark:border-slate-700 dark:group-hover:text-white"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>
    @endif
</{{ $tag }}>
