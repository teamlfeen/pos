<x-layouts.admin title="الخرائط" subtitle="مفتاح خرائط Google لصفحة «مواقع الفروع» في المتاجر الإلكترونية. دون مفتاح، يرى العملاء روابط الاتجاهات فقط.">
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.maps.update') }}" class="card space-y-4 lg:col-span-2">
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('مفتاح Google Maps') }}</h2>
            <div>
                <label class="label" for="maps-key">{{ __('مفتاح Maps JavaScript API') }}</label>
                <input id="maps-key" name="key" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" required placeholder="{{ $hasKey ? __('•••••••• محفوظ — اكتب مفتاحًا جديدًا لاستبداله') : 'AIza…' }}">
                @error('key')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                <ul class="mt-2 list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('فعّل في Google Cloud واجهات Maps JavaScript API وGeocoding API وPlaces API (New). المفتاح نفسه يرسم خريطة الفروع، وخريطة عنوان التوصيل وبحثها في المنيو الإلكتروني.') }}</li>
                    <li>{{ __('يظهر المفتاح في متصفح العميل لأن الخريطة تُرسم فيه، فقيّده بالنطاقات (HTTP referrers): ‎*.lfeen.com/*‎ ونطاقات المتاجر.') }}</li>
                    <li>{{ __('يُحفظ المفتاح مشفّرًا ولا يُعرض بعد الحفظ.') }}</li>
                </ul>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @if ($hasKey)<button name="remove" value="1" formnovalidate class="btn btn-ghost text-rose-600 dark:text-rose-400" onclick="return confirm(@js(__('إزالة المفتاح؟ ستختفي خريطة الفروع من المتاجر.')))">{{ __('إزالة المفتاح') }}</button>@endif
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>

        <form method="POST" action="{{ route('admin.maps.update') }}" class="card space-y-4 lg:col-span-2" data-national-key>
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('العنوان الوطني (سُبل)') }}</h2>
            <div>
                <label class="label" for="nat-key">{{ __('مفتاح واجهة العنوان الوطني (api_key)') }}</label>
                <input id="nat-key" name="national_key" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ $hasNational ? __('•••••••• محفوظ — اكتب مفتاحًا جديدًا لاستبداله') : '' }}">
                @error('national_key')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                <ul class="mt-2 list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('خرائط Google لا تعرف العنوان المختصر ولا الرقم الإضافي، فيُقرآن من سُبل حسب موقع الدبوس في نافذة العنوان بالمتجر.') }}</li>
                    <li>{{ __('اشترك في «واجهات العنوان الوطني» من بوابة مطوري سُبل (api.address.gov.sa) وانسخ المفتاح. يبقى على الخادم مشفّرًا ولا يصل المتصفح.') }}</li>
                </ul>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @if ($hasNational)<button name="remove_national" value="1" formnovalidate class="btn btn-ghost text-rose-600 dark:text-rose-400">{{ __('إزالة المفتاح') }}</button>@endif
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>

        <div class="space-y-5 lg:col-start-3 lg:row-span-2 lg:row-start-1">
            <div class="card">
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('خريطة الفروع') }}</dt><dd><span class="badge {{ $hasKey ? 'badge-good' : 'badge-warn' }}">{{ $hasKey ? __('تعمل') : __('موقوفة') }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('فروع لها موقع') }}</dt><dd class="font-bold tabular-nums">{{ $located }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('فروع بلا موقع') }}</dt><dd class="font-bold tabular-nums">{{ $missing }}</dd></div>
                </dl>
            </div>
            <form method="POST" action="{{ route('admin.maps.locate') }}" class="card space-y-3">
                @csrf
                <h2 class="font-bold">{{ __('تحديد مواقع الفروع') }}</h2>
                <p class="text-sm leading-6 text-slate-500">{{ __('للفروع التي لها رابط خرائط مختصر أو عنوان وطني دون إحداثيات. يُحدَّد موقع الفرع تلقائيًا أيضًا عند حفظه.') }}</p>
                <button class="btn btn-ghost w-full" @disabled(! $missing)>{{ __('تحديد المواقع الآن') }}</button>
            </form>
        </div>
    </div>
</x-layouts.admin>
