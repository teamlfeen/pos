{{-- تصميم المتجر ← الصفحات (TAS-2785، TAS-2837): صفحات يبنيها التاجر بالأقسام من قالب جاهز أو صفحة فارغة --}}
@php($B = \App\Services\StorePageBlocks::class)
@php($livePay = $pages->isNotEmpty() ? $store->livePaymentLogos() : [])
<section class="card" id="panel-pages" data-panel="pages">
    <div class="flex flex-wrap items-center gap-2">
        <div class="min-w-0 flex-1">
            <h2 class="text-base font-bold">{{ __('صفحات المتجر') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('ابنِ صفحات مثل «برنامج الولاء» و«من نحن» بأقسام جاهزة ترتبها وتلوّنها، وترى النتيجة على الجوال وسطح المكتب قبل الحفظ.') }}</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-page', {template: 'blank', is_active: 1}, '{{ route('online-stores.pages.store', $store) }}', 'POST')">+ {{ __('صفحة') }}</button>
    </div>
    @if ($pages->isEmpty())
        <div class="mt-4 rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700" data-pages-empty>{{ __('لا توجد صفحات بعد.') }}</div>
    @else
        <ul class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-700" data-pages>
            @foreach ($pages as $p)
                <li class="flex flex-wrap items-center gap-3 p-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $p->title }}@if ($p->title_en)<span class="text-slate-500"> · {{ $p->title_en }}</span>@endif @unless ($p->is_active)<span class="ms-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('مخفية') }}</span>@endunless</div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                            <span>{{ __(':n أقسام', ['n' => count($p->sections())]) }}</span>
                            @foreach ((array) $p->show_in as $place)<span class="rounded-full border border-slate-200 px-2 py-0.5 dark:border-slate-700">{{ __($B::SHOW_IN[$place] ?? $place) }}</span>@endforeach
                            @if ($p->hide_chrome)<span class="rounded-full border border-slate-200 px-2 py-0.5 dark:border-slate-700">{{ __('صفحة هبوط') }}</span>@endif
                            <a href="{{ \App\Services\StoreLanding::shortUrl($store, $p) ?? $p->url($store) }}" target="_blank" class="truncate hover:underline" dir="ltr">{{ \App\Services\StoreLanding::shortUrl($store, $p) ?? $p->url($store) }}</a>
                        </div>
                        {{-- نص يذكر طريقة دفع لم تعد مفعّلة (TAS-3771): المتغير يتحدث وحده --}}
                        @if ($stale = \App\Support\StorePageVars::stale($p->sections(), $livePay))
                            <p class="mt-1 text-xs font-medium text-slate-800 dark:text-slate-100" data-page-stale>⚠ {{ __('تذكر الصفحة «:names» وهي غير مفعّلة الآن. اكتب {طرق_الدفع} بدلها ليتحدث النص وحده.', ['names' => implode(__('، '), array_map('__', $stale))]) }}</p>
                        @endif
                        @if ($st = $pageStats[$p->id] ?? null)
                            <div class="mt-1 flex flex-wrap gap-x-3 text-xs tabular-nums text-slate-500" data-page-row-stats title="{{ __('آخر 30 يومًا') }}">
                                <span>{{ __(':n زيارة', ['n' => number_format($st['views'])]) }}</span><span>{{ __(':n نقرة', ['n' => number_format($st['clicks'])]) }}</span><span>{{ __(':n طلب', ['n' => number_format($st['orders'])]) }}</span>@if ($st['converts'])<span>{{ __(':n اشتراك', ['n' => number_format($st['converts'])]) }}</span>@endif
                            </div>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-3 text-xs">
                        <a href="{{ route('online-stores.pages.edit', [$store, $p]) }}" class="btn btn-ghost h-8 px-3 text-xs" data-page-edit>{{ __('تصميم الصفحة') }}</a>
                        <form method="POST" action="{{ route('online-stores.pages.destroy', [$store, $p]) }}" onsubmit="return confirm('{{ __('حذف صفحة :name؟', ['name' => $p->title]) }}')">@csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('حذف') }}</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>

<x-form-dialog id="dlg-page" :label="__('صفحة')" :action="'#'" wide>
    <div><label class="label" for="pg-title">{{ __('العنوان') }}</label><input id="pg-title" name="title" class="input" required maxlength="120" placeholder="{{ __('مثال: من نحن') }}"></div>
    <div><label class="label" for="pg-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="pg-title-en" name="title_en" class="input" dir="ltr" maxlength="120" placeholder="About us"></div>
    <fieldset class="sm:col-span-2">
        <legend class="label">{{ __('ابدأ من') }}</legend>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ($B::TEMPLATES as $k => $label)
                <label class="flex cursor-pointer flex-col gap-1 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                    <span class="flex items-center gap-2 font-semibold"><input type="radio" name="template" value="{{ $k }}" @checked($k === 'blank')>{{ __($label) }}</span>
                    <span class="text-xs text-slate-500">{{ __($B::TEMPLATE_HINTS[$k]) }}</span>
                </label>
            @endforeach
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('قوالب الهبوط (العروض والإطلاق والمناسبات وجمع الأرقام) تبدأ بلا رأس المتجر وتذييله، ويمكنك إظهارهما من المحرر.') }}</p>
    </fieldset>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('منشورة') }}</label>
</x-form-dialog>
