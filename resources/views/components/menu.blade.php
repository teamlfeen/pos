@props(['label', 'primary' => false, 'icon' => null])
{{-- قائمة منسدلة: <x-menu label="طباعة"> وبداخلها <div class="menu-sec">عنوان</div> و<a class="menu-item">…</a>؛ تُغلق بالنقر خارجها أو على عنصر أو Esc --}}
<details {{ $attributes->merge(['class' => 'relative']) }} data-menu>
    <summary @class(['btn list-none cursor-pointer select-none [&::-webkit-details-marker]:hidden', 'btn-primary' => $primary, 'btn-ghost' => ! $primary])>
        @if ($icon)<x-icon :name="$icon" class="size-4" />@endif{{ $label }}
        <svg class="size-3.5 opacity-70 transition-transform [[open]>summary>&]:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
    </summary>
    <div class="absolute end-0 top-full z-40 mt-1.5 max-h-[70vh] min-w-64 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 text-slate-800 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" role="menu">{{ $slot }}</div>
</details>
