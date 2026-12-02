{{-- صفحة الصيانة وحالة المتجر (TAS-2920): ما يراه العملاء حين يكون المتجر في «صيانة»، ومعاينتها، ومن ينتظرون الافتتاح --}}
@php
    use App\Models\OnlineStore;
    $state = $store->state();
    $help = ['open' => __('يرى العملاء المتجر ويطلبون منه.'), 'closed' => __('يرى العملاء المتجر ومنتجاته مع شريط «المتجر مغلق»، ولا يستطيعون الطلب.'), 'maintenance' => __('يرى العملاء صفحة الصيانة فقط، وأنت ترى المتجر كاملًا برابط «معاينة المتجر».')];
    $local = fn ($v) => $v ? str_replace(' ', 'T', $v) : null;
@endphp
<x-layouts.app :title="__('صفحة الصيانة').' — '.$store->name" :subtitle="__('اختر حالة المتجر، وصمّم الصفحة التي يراها العملاء أثناء الصيانة.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
        <a href="{{ \App\Http\Middleware\StoreGate::previewUrl($store) }}" target="_blank" class="btn btn-ghost" data-preview-store>{{ __('معاينة المتجر') }} ↗</a>
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <form method="POST" action="{{ route('online-stores.maintenance.update', $store) }}" enctype="multipart/form-data" class="card space-y-5" data-maintenance-form>
            @csrf @method('PUT')
            <fieldset>
                <legend class="label">{{ __('حالة المتجر') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (OnlineStore::STATES as $k => $label)
                        <label class="fd-check"><input type="radio" name="state" value="{{ $k }}" required class="mt-0.5 size-4 shrink-0 accent-slate-900 dark:accent-white" @checked(old('state', $state) === $k)><span><span class="block font-medium">{{ __($label) }}</span><span class="text-xs text-slate-500">{{ $help[$k] }}</span></span></label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="m-title">{{ __('العنوان') }}</label><input id="m-title" name="title" class="input" maxlength="120" value="{{ old('title', $page['title']) }}" placeholder="{{ __('نعود قريبًا') }}"></div>
                <div><label class="label" for="m-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="m-title-en" name="title_en" class="input" dir="ltr" maxlength="120" value="{{ old('title_en', $page['title_en']) }}" placeholder="We'll be back soon"></div>
                <div><label class="label" for="m-text">{{ __('النص') }}</label><textarea id="m-text" name="text" rows="3" class="input" maxlength="1000" placeholder="{{ __('نجهّز المتجر لتجربة أفضل. شكرًا لصبرك، وسنعود خلال وقت قصير.') }}">{{ old('text', $page['text']) }}</textarea></div>
                <div><label class="label" for="m-text-en">{{ __('النص بالإنجليزية') }}</label><textarea id="m-text-en" name="text_en" rows="3" class="input" dir="ltr" maxlength="1000" placeholder="We're improving the store for a better experience. Thanks for your patience — we'll be back shortly.">{{ old('text_en', $page['text_en']) }}</textarea></div>
                <p class="-mt-1 text-xs text-slate-500 sm:col-span-2">{{ __('اترك الحقل فارغًا ليظهر النص الجاهز.') }}</p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="m-image">{{ __('الصورة') }}</label>
                    @if ($page['image'])
                        <div class="mb-2 flex items-center gap-3"><img src="{{ $store->bannerUrl($page['image']) }}" alt="" class="h-16 w-28 rounded-lg object-cover"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remove_image" value="1"> {{ __('حذف الصورة') }}</label></div>
                    @endif
                    <input id="m-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="input" data-crop="1600x900,1600x600,1200x1200" data-crop-title="{{ __('صورة صفحة الصيانة') }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('صورة عريضة تظهر أعلى الصفحة. بلا صورة يظهر شعار المنشأة.') }}</p>
                </div>
                <label class="fd-check sm:col-span-2"><input type="hidden" name="logo" value="0"><input type="checkbox" name="logo" value="1" @checked(old('logo', $page['logo']))><span><span class="block font-medium">{{ __('إظهار الشعار حين لا توجد صورة') }}</span></span></label>
                <div><label class="label" for="m-return">{{ __('موعد العودة') }}</label><input id="m-return" name="return_at" type="datetime-local" class="input" dir="ltr" value="{{ old('return_at', $local($page['return_at'])) }}"><p class="mt-1 text-xs text-slate-500">{{ __('بتوقيت الرياض. يختفي بعد مروره.') }}</p></div>
                <label class="fd-check self-start sm:mt-6"><input type="hidden" name="countdown" value="0"><input type="checkbox" name="countdown" value="1" @checked(old('countdown', $page['countdown']))><span><span class="block font-medium">{{ __('عدّاد تنازلي') }}</span><span class="text-xs text-slate-500">{{ __('أيام وساعات ودقائق حتى موعد العودة') }}</span></span></label>
                <div><label class="label" for="m-phone">{{ __('جوال التواصل') }}</label><input id="m-phone" name="phone" class="input" dir="ltr" maxlength="20" value="{{ old('phone', $page['phone']) }}" placeholder="{{ $store->phone ?: '05xxxxxxxx' }}"></div>
                <div><label class="label" for="m-wa">{{ __('رقم واتساب') }}</label><input id="m-wa" name="whatsapp" class="input" dir="ltr" maxlength="20" value="{{ old('whatsapp', $page['whatsapp']) }}" placeholder="05xxxxxxxx"></div>
                <label class="fd-check sm:col-span-2"><input type="hidden" name="notify" value="0"><input type="checkbox" name="notify" value="1" @checked(old('notify', $page['notify']))><span><span class="block font-medium">{{ __('زر «أبلغني عند الافتتاح»') }}</span><span class="text-xs text-slate-500">{{ \App\Support\Sms::available() ? __('يكتب العميل جواله، وتصله رسالة نصية حين تفتح المتجر.') : __('تُحفظ الجوالات، والرسائل تحتاج ضبط مزوّد الرسائل النصية في الخادم.') }}</span></span></label>
            </div>

            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
                <a href="{{ \App\Http\Middleware\StoreGate::previewUrl($store, true) }}" target="_blank" class="btn btn-ghost" data-preview-page>{{ __('فتح صفحة الصيانة') }} ↗</a>
            </div>
        </form>

        <div class="space-y-4">
            <div class="card !p-0 overflow-hidden">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-4 py-2.5 text-sm dark:border-slate-800"><span class="font-semibold">{{ __('معاينة صفحة الصيانة') }}</span><span class="text-xs text-slate-500">{{ __('تتحدث بعد الحفظ') }}</span></div>
                <iframe src="{{ \App\Http\Middleware\StoreGate::previewUrl($store, true) }}" title="{{ __('معاينة صفحة الصيانة') }}" class="block h-[36rem] w-full bg-slate-50 dark:bg-slate-950" loading="lazy" data-preview-frame></iframe>
            </div>
            <div class="card">
                <div class="flex items-center justify-between gap-2"><h3 class="font-bold">{{ __('ينتظرون الافتتاح') }}</h3><span class="badge tabular-nums" data-waiting>{{ $waiting }}</span></div>
                <p class="mt-1 text-xs text-slate-500">{{ __('حين تختار «مفتوح» وتحفظ، تصل رسالة لكل من سجّل جواله.') }}</p>
                @if ($alerts->isNotEmpty())
                    <ul class="mt-3 divide-y divide-slate-200 text-sm dark:divide-slate-800">
                        @foreach ($alerts as $a)
                            <li class="flex items-center justify-between gap-2 py-2"><span dir="ltr" class="tabular-nums">{{ $a->phone }}</span><span class="text-xs text-slate-500">{{ $a->notified_at ? __('أُبلغ :at', ['at' => $a->notified_at->format('Y-m-d H:i')]) : $a->created_at->format('Y-m-d H:i') }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>
