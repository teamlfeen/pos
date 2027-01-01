{{-- اختيار مكان بدبوس على الخريطة (TAS-3047): $name بادئة الحقول (ordering[point] أو point)، و$lat/$lng القيم، و$center مركز البداية [lat,lng] أو null --}}
<div class="space-y-2" data-place-picker data-center='@json($center ?? null)'>
    @include('partials.map-search')
    <div class="isolate h-64 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" data-pp-map></div>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
        <span>{{ __('انقر المكان على الخريطة أو اسحب الدبوس.') }}</span>
        <bdi class="tabular-nums text-slate-700 dark:text-slate-300" data-pp-state></bdi>
        <button type="button" class="underline" hidden data-pp-clear>{{ __('إزالة الموقع') }}</button>
    </div>
    <input type="hidden" name="{{ $name }}[lat]" value="{{ $lat ?? '' }}" data-pp-lat>
    <input type="hidden" name="{{ $name }}[lng]" value="{{ $lng ?? '' }}" data-pp-lng>
</div>
