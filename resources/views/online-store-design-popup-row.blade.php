{{-- نافذة منبثقة واحدة في «تصميم المتجر» (TAS-2833). $p = null لقالب نافذة جديدة. الأسماء تُبنى عند الحفظ من data-pp --}}
@php
    $P = \App\Services\StorePopups::class;
    $p ??= ['id' => null, 'on' => true, 'name' => null, 'image' => null, 'title' => null, 'title_en' => null, 'body' => null, 'body_en' => null, 'note' => null, 'note_en' => null,
        'action' => 'link', 'button' => null, 'button_en' => null, 'link' => null, 'coupon' => null, 'trigger' => 'delay', 'delay' => 5, 'repeat' => 'once', 'days' => 7,
        'pages' => [], 'devices' => 'all', 'starts_at' => null, 'ends_at' => null, 'reopen' => null, 'reopen_en' => null, 'shape' => 'center', 'audience' => 'all'];
    $stat ??= null;
    $img = $p['image'] ? \App\Support\StoreDomain::route('store.banner', [$store->slug, basename($p['image'])]) : '';
    $f = 'input !py-1.5 text-sm';
    $dt = fn ($v) => $v ? str_replace(' ', 'T', $v) : '';
@endphp
<details class="card group !p-0" data-pp-row @if (($loop ?? null)?->first) open @endif>
    <summary class="flex cursor-pointer list-none items-center gap-2 p-4 [&::-webkit-details-marker]:hidden">
        <svg class="size-4 shrink-0 text-slate-400 transition group-open:rotate-90 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
        <span class="min-w-0 flex-1 truncate font-medium" data-pp-summary>{{ $p['name'] ?: $p['title'] }}</span>
        {{-- إحصاءات آخر 30 يومًا (TAS-2976) --}}
        @if ($stat)<span class="hidden text-xs text-slate-500 tabular-nums sm:inline" data-pp-stats title="{{ __('آخر 30 يومًا') }}">{{ __('ظهرت :v · نقرات :c · تحويل :t', ['v' => $stat['views'], 'c' => $stat['clicks'], 't' => $stat['converts']]) }}@if ($stat['orders'] !== null) · {{ __('طلبات بالكود :n', ['n' => $stat['orders']]) }}@endif</span>@endif
        <span class="badge" data-pp-off @if ($p['on']) hidden @endif>{{ __('متوقفة') }}</span>
        <span class="flex shrink-0 gap-0.5">
            <button type="button" class="icon-btn !min-w-8 !h-8" data-pp-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
            <button type="button" class="icon-btn !min-w-8 !h-8" data-pp-move="1" aria-label="{{ __('أسفل') }}">↓</button>
            <button type="button" class="icon-btn !min-w-8 !h-8 text-rose-600" data-pp-remove aria-label="{{ __('حذف') }}">✕</button>
        </span>
    </summary>
    <div class="space-y-4 border-t border-slate-100 p-4 dark:border-slate-800">
        <input type="hidden" data-pp="id" value="{{ $p['id'] }}">
        <input type="hidden" data-pp="remove_image" value="0">
        <div class="flex flex-wrap items-center gap-3">
            <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" data-pp="on" value="0"><input type="checkbox" data-pp="on" value="1" @checked($p['on'])> {{ __('مفعّلة') }}</label>
            <input data-pp="name" value="{{ $p['name'] }}" class="{{ $f }} min-w-0 flex-1" maxlength="60" placeholder="{{ __('اسم داخلي (مثل: عرض رمضان)') }}" aria-label="{{ __('الاسم الداخلي') }}">
        </div>

        <fieldset>
            <legend class="label">{{ __('شكل النافذة') }}</legend>
            <select data-pp="shape" class="{{ $f }} sm:max-w-xs" aria-label="{{ __('شكل النافذة') }}">@foreach ($P::SHAPES as $k => $l)<option value="{{ $k }}" @selected($p['shape'] === $k)>{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('الشريط السفلي لا يغطي الصفحة. والصفحة الكاملة تملأ الشاشة بصورتها، وتناسب الترحيب والعروض الكبيرة.') }}</p>
        </fieldset>

        <fieldset class="space-y-2">
            <legend class="label">{{ __('الصورة أعلى النافذة') }}</legend>
            <div class="flex flex-wrap items-center gap-3">
                <span data-pp-img data-src="{{ $img }}">@if ($img)<img src="{{ $img }}" alt="" class="h-16 w-24 rounded-lg object-cover">@endif</span>
                <input type="file" data-pp="file" accept="image/jpeg,image/png,image/webp" class="text-sm" data-crop="1200x800,1080x1080" data-crop-shape="rounded" data-crop-title="{{ __('صورة النافذة') }}" aria-label="{{ __('الصورة') }}">
                <button type="button" class="text-xs text-rose-600 underline" data-pp-noimg>{{ __('بلا صورة') }}</button>
            </div>
            <p class="text-xs text-slate-500">{{ __('بنسبة 16:10 تقريبًا (مثل 1200×750). اختيارية.') }}</p>
        </fieldset>

        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label">{{ __('العنوان') }}</label><input data-pp="title" value="{{ $p['title'] }}" class="{{ $f }}" maxlength="80" dir="rtl" lang="ar"></div>
            <div><label class="label">{{ __('العنوان بالإنجليزية') }}</label><input data-pp="title_en" value="{{ $p['title_en'] }}" class="{{ $f }}" maxlength="80" dir="ltr" lang="en"></div>
            <div><label class="label">{{ __('النص') }}</label><textarea data-pp="body" rows="3" class="{{ $f }}" maxlength="300" dir="rtl" lang="ar">{{ $p['body'] }}</textarea></div>
            <div><label class="label">{{ __('النص بالإنجليزية') }}</label><textarea data-pp="body_en" rows="3" class="{{ $f }}" maxlength="300" dir="ltr" lang="en">{{ $p['body_en'] }}</textarea></div>
        </div>

        <fieldset class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-medium">{{ __('الزر') }}</legend>
            <select data-pp="action" class="{{ $f }}" aria-label="{{ __('نوع الزر') }}">@foreach ($P::ACTIONS as $k => $l)<option value="{{ $k }}" @selected($p['action'] === $k)>{{ __($l) }}</option>@endforeach</select>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label">{{ __('نص الزر') }}</label><input data-pp="button" value="{{ $p['button'] }}" class="{{ $f }}" maxlength="30" dir="rtl" lang="ar" placeholder="{{ __('تلقائي') }}"></div>
                <div><label class="label">{{ __('نص الزر بالإنجليزية') }}</label><input data-pp="button_en" value="{{ $p['button_en'] }}" class="{{ $f }}" maxlength="30" dir="ltr" lang="en"></div>
                <div class="sm:col-span-2" data-pp-for="link"><label class="label">{{ __('الرابط') }}</label><input data-pp="link" value="{{ $p['link'] }}" class="{{ $f }}" maxlength="300" dir="ltr" placeholder="/s/{{ $store->slug }}/products"></div>
                <div class="sm:col-span-2" data-pp-for="coupon signup"><label class="label">{{ __('كود الخصم') }}</label><input data-pp="coupon" value="{{ $p['coupon'] }}" class="{{ $f }} font-mono uppercase" maxlength="30" dir="ltr" pattern="[A-Za-z0-9_\-]+"><p class="mt-1 text-xs text-slate-500">{{ __('أنشئ الكود أولًا في «العروض». يُنسخ للزائر ويُطبّق تلقائيًا عند إتمام الطلب.') }}</p></div>
                <p class="text-xs text-slate-500 sm:col-span-2" data-pp-for="signup">{{ __('يرى الزائر زر التسجيل، ويظهر له الكود بعد أن يسجّل دخوله بحسابه في المتجر.') }}</p>
                <p class="text-xs text-slate-500 sm:col-span-2" data-pp-for="subscribe">{{ __('يكتب الزائر جواله فيُحفظ عميلًا موافقًا على رسائل التسويق، ويظهر في «مشتركو العروض».') }}</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label">{{ __('ملاحظة صغيرة') }}</label><input data-pp="note" value="{{ $p['note'] }}" class="{{ $f }}" maxlength="120" dir="rtl" lang="ar"></div>
                <div><label class="label">{{ __('الملاحظة بالإنجليزية') }}</label><input data-pp="note_en" value="{{ $p['note_en'] }}" class="{{ $f }}" maxlength="120" dir="ltr" lang="en"></div>
            </div>
        </fieldset>

        <fieldset class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-medium">{{ __('متى تظهر') }}</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label">{{ __('الوقت') }}</label><select data-pp="trigger" class="{{ $f }}">@foreach ($P::TRIGGERS as $k => $l)<option value="{{ $k }}" @selected($p['trigger'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div data-pp-delay><label class="label">{{ __('بعد (ثانية)') }}</label><input type="number" data-pp="delay" value="{{ $p['delay'] }}" min="1" max="120" class="{{ $f }}"></div>
                <div><label class="label">{{ __('التكرار') }}</label><select data-pp="repeat" class="{{ $f }}">@foreach ($P::REPEATS as $k => $l)<option value="{{ $k }}" @selected($p['repeat'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div data-pp-days><label class="label">{{ __('كل (يوم)') }}</label><input type="number" data-pp="days" value="{{ $p['days'] }}" min="1" max="90" class="{{ $f }}"></div>
                <div><label class="label">{{ __('الأجهزة') }}</label><select data-pp="devices" class="{{ $f }}">@foreach ($P::DEVICES as $k => $l)<option value="{{ $k }}" @selected($p['devices'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label">{{ __('لمن تظهر') }}</label><select data-pp="audience" class="{{ $f }}">@foreach ($P::AUDIENCES as $k => $l)<option value="{{ $k }}" @selected($p['audience'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
            </div>
            <div>
                <div class="label">{{ __('الصفحات') }} <span class="font-normal text-slate-500">{{ __('(بلا اختيار = كل الصفحات)') }}</span></div>
                <div class="flex flex-wrap gap-x-4 gap-y-2">
                    @foreach ($P::PAGES as $k => $l)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" data-pp="pages" value="{{ $k }}" @checked(in_array($k, $p['pages'], true))> {{ __($l) }}</label>@endforeach
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label">{{ __('من (بتوقيت الرياض)') }}</label><input type="datetime-local" data-pp="starts_at" value="{{ $dt($p['starts_at']) }}" class="{{ $f }}"></div>
                <div><label class="label">{{ __('إلى (بتوقيت الرياض)') }}</label><input type="datetime-local" data-pp="ends_at" value="{{ $dt($p['ends_at']) }}" class="{{ $f }}"></div>
            </div>
        </fieldset>

        <div>
            <div class="label">{{ __('زر إعادة الفتح في الرأس') }}</div>
            <p class="mb-2 text-xs text-slate-500">{{ __('بعد أن يغلق الزائر النافذة يبقى في رأس المتجر زر صغير بهذا النص يعيد فتحها. اتركه فارغًا لإخفائه.') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <input data-pp="reopen" value="{{ $p['reopen'] }}" class="{{ $f }}" maxlength="40" dir="rtl" lang="ar" placeholder="{{ __('مثل: اشترك في العروض') }}" aria-label="{{ __('نص الزر') }}">
                <input data-pp="reopen_en" value="{{ $p['reopen_en'] }}" class="{{ $f }}" maxlength="40" dir="ltr" lang="en" aria-label="{{ __('نص الزر بالإنجليزية') }}">
            </div>
        </div>
    </div>
</details>
