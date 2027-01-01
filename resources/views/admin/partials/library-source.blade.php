{{-- مصدر المكتبة وآخر تحديث وتقدّم الاستيراد (TAS-2983) --}}
@php($sync = (array) $lib->sync)
<dl class="mt-3 space-y-1 text-sm" data-library-source>
    <div class="flex flex-wrap gap-x-2"><dt class="text-slate-500">{{ __('المصدر:') }}</dt>
        <dd>@if ($lib->source === 'openfoodfacts')<a href="{{ \App\Services\LibraryImport\OpenFoodFacts::LICENSE_URL }}" target="_blank" rel="noopener" class="underline">Open Food Facts</a> <span class="text-slate-500">({{ __('ترخيص ODbL، ويُذكر المصدر') }})</span>@else{{ __('أصناف المنصة (يدوي أو ملف CSV)') }}@endif</dd></div>
    <div class="flex flex-wrap gap-x-2"><dt class="text-slate-500">{{ __('آخر تحديث:') }}</dt>
        <dd>@if ($at = $lib->synced_at ?? ($lib->items_max_updated_at ? \Illuminate\Support\Carbon::parse($lib->items_max_updated_at) : null))<bdi dir="ltr">{{ $at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi>@else{{ __('لم يُحدَّث بعد') }}@endif</dd></div>
    @if ($lib->barcode_lookup)<div class="text-slate-500">{{ __('يُقترح صنفها بمسح الباركود في كل المتاجر، ولو لم تُفعّل المكتبة.') }}</div>@endif
    @if (! empty($sync['queue']))<div>{{ __('الاستيراد جارٍ: يكمل ليلًا من حيث توقف.') }} <span class="text-slate-500">({{ __('أُضيف :a، وحُدِّث :u', ['a' => number_format($sync['added'] ?? 0), 'u' => number_format($sync['updated'] ?? 0)]) }})</span></div>@endif
    @if (! empty($sync['error']))<div class="text-rose-600 dark:text-rose-400">{{ __('آخر محاولة فشلت:') }} <bdi dir="ltr">{{ $sync['error'] }}</bdi></div>@endif
</dl>
