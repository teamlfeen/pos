{{-- عنوان قسم في الرئيسية (TAS-2976): العنوان وعنوانه الفرعي، والمحاذاة ومكان «عرض الكل» من «الخط والعناوين». part=foot يرسم زر «عرض الكل» بعد المنتجات --}}
@php
    $hs = $design['style'];
    $mid = $hs['head_align'] === 'center';
    $at = $hs['more_at'];
@endphp
@if (($part ?? 'head') === 'foot')
    @if ($more && $at === 'bottom')<div class="mt-4 text-center"><a href="{{ $more }}" class="inline-flex items-center rounded-full border border-slate-300 px-5 py-2 text-sm font-semibold hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-sec-more="bottom">{{ $moreText }}</a></div>@endif
@else
    <div @class(['mb-4 flex gap-3', 'items-end justify-between' => ! $mid && $at !== 'under', 'flex-col items-start gap-1' => ! $mid && $at === 'under', 'relative flex-col items-center gap-1 text-center' => $mid]) data-sec-head="{{ $hs['head_align'] }}">
        <div class="min-w-0">
            <h2 class="store-h text-xl font-bold">{{ $s['title'] }}</h2>
            @if ($s['subtitle'])<p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-sec-sub>{{ $s['subtitle'] }}</p>@endif
        </div>
        @if ($more && $at !== 'bottom')<a href="{{ $more }}" @class(['shrink-0 text-sm font-medium text-slate-500 hover:underline', 'sm:absolute sm:bottom-0 sm:end-0' => $mid && $at === 'side']) data-sec-more="{{ $at }}">{{ $moreText }}</a>@endif
    </div>
@endif
