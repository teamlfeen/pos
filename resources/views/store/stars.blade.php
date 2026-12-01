{{-- نجوم التقييم للعرض (TAS-2843): $v من 0 إلى 5 بكسور، و$size لكل نجمة. الملء من بداية السطر (يمين في العربية) --}}
@php $size ??= 'h-4 w-4'; $pct = max(0, min(100, (float) $v / 5 * 100)); @endphp
<span class="relative inline-flex shrink-0 align-middle" role="img" aria-label="{{ __(':n من 5', ['n' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.')]) }}" data-stars="{{ $v }}">
    <span class="flex text-slate-300 dark:text-slate-600" aria-hidden="true">@for ($i = 0; $i < 5; $i++)<svg class="{{ $size }}" viewBox="0 0 20 20" fill="currentColor"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>@endfor</span>
    <span class="absolute inset-y-0 start-0 flex overflow-hidden text-amber-400" style="width: {{ $pct }}%" aria-hidden="true">@for ($i = 0; $i < 5; $i++)<svg class="{{ $size }} shrink-0" viewBox="0 0 20 20" fill="currentColor"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>@endfor</span>
</span>
