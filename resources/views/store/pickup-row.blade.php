{{-- سطر فرع الاستلام (Pickup.bind في store/layout): العلامة وبجوارها اسم الفرع و«تغيير»، وتحتهما العنوان، والتوفر في آخر الصف (طلب حسن 30/11 18:04).
     النقر على السطر يفتح نافذة الفروع وتوفرها. $split: خانة موافقة العميل على التجهيز من أكثر من فرع.
     $inline (إتمام الطلب، TAS-3836): نقاط الاستلام كلها قائمة اختيار تحت بطاقة «استلام»، لكل نقطة شعارها واسمها وموقعها، بدل السطر الواحد ونافذته --}}
@if (! empty($inline))
<div id="{{ $id }}" hidden data-pickup-row>
    <div class="mb-2 text-sm font-bold">{{ __('نقاط الاستلام') }}</div>
    <ul data-pk-inline class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('نقاط الاستلام') }}"></ul>
    <div data-pk-note class="mt-2 hidden text-xs leading-5 text-amber-700 dark:text-amber-400"></div>
    @if (! empty($split))
        <label data-pk-split class="mt-2 hidden cursor-pointer items-start gap-2 text-xs leading-5"><input type="checkbox" name="split" value="1" class="mt-0.5"> <span>{{ __('أوافق على تجهيز طلبي من أكثر من فرع ثم استلامه من هذا الفرع.') }}</span></label>
    @endif
</div>
@else
<div id="{{ $id }}" hidden class="rounded-xl border border-slate-200 bg-white text-sm dark:border-slate-700 dark:bg-slate-900" data-pickup-row>
    <div class="flex cursor-pointer items-center gap-3 px-4 py-3" data-pk-open title="{{ __('فرع الاستلام') }}">
        <img alt="" hidden class="size-9 shrink-0 rounded-lg bg-white object-contain p-0.5 ring-1 ring-slate-200 dark:ring-slate-700" data-pk-logo>
        <svg data-pk-icon class="h-5 w-5 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l1.5-5h15L21 9M3 9h18M3 9v1a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0V9M5 13v7h14v-7M10 20v-4h4v4"/></svg>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-1.5 leading-6">
                <span class="sr-only">{{ __('الاستلام من:') }}</span>
                <b dir="auto">{{ $store->title() }}</b><span class="text-slate-400" aria-hidden="true">·</span><span data-pk-name dir="auto" class="font-medium"></span>
                <button type="button" data-pk-change class="ms-1 rounded-md px-1.5 text-xs font-semibold text-slate-600 underline underline-offset-4 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ __('تغيير') }}</button>
            </div>
            <div data-pk-addr dir="auto" class="truncate text-xs leading-5 text-slate-500"></div>
        </div>
        <span data-pk-status class="shrink-0 whitespace-nowrap font-semibold"></span>
    </div>
    <div data-pk-note class="hidden border-t border-slate-100 px-4 py-2 text-xs leading-5 text-amber-700 dark:border-slate-800 dark:text-amber-400"></div>
    @if (! empty($split))
        <label data-pk-split class="hidden cursor-pointer items-start gap-2 border-t border-slate-100 px-4 py-2 text-xs leading-5 dark:border-slate-800"><input type="checkbox" name="split" value="1" class="mt-0.5"> <span>{{ __('أوافق على تجهيز طلبي من أكثر من فرع ثم استلامه من هذا الفرع.') }}</span></label>
    @endif
</div>
@endif
