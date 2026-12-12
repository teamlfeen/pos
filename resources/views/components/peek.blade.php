@props(['title', 'subtitle' => null, 'avatar' => null, 'badge' => null, 'tone' => null, 'href' => null, 'wide' => false])
{{-- محتوى نافذة التفاصيل المنبثقة (window.peek في app.js): رأس بالاسم والحالة، ثم الأقسام، وزر «الملف الكامل». يُعاد من الخادم عند هيدر X-Peek. --}}
<div data-peek-title="{{ $title }}" @if ($wide) data-peek-wide @endif>
    <div class="flex items-start gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        @if ($avatar !== null)
            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-slate-900 text-lg font-bold text-white dark:bg-white dark:text-slate-900">{{ $avatar }}</span>
        @endif
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-lg font-extrabold leading-tight">{{ $title }}</h3>
                @if ($badge)<span @class(['badge', 'badge-'.$tone => $tone])>{{ $badge }}</span>@endif
            </div>
            @if ($subtitle)<p class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</p>@endif
        </div>
        <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-peek-close aria-label="{{ __('إغلاق') }}">✕</button>
    </div>
    <div class="max-h-[calc(92dvh-9rem)] space-y-5 overflow-y-auto px-5 py-4" data-peek-body>{{ $slot }}</div>
    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
        {{ $actions ?? '' }}
        @if ($href)<a href="{{ $href }}" class="btn btn-primary">{{ __('الملف الكامل') }}</a>@endif
    </div>
</div>
