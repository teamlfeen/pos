<x-layouts.admin title="إعدادات المتاجر" subtitle="سياسات تنطبق على كل المتاجر الإلكترونية في المنصة.">
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.store-settings.update') }}" class="card space-y-4 lg:col-span-2">
            @csrf @method('PUT')
            <div><h2 class="font-bold">{{ __('حجز الكمية لطلبات المتجر') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('متى تُحجز كمية الطلب حتى لا تُباع لعميل آخر. الحجز يُفك تلقائيًا إذا رُفض الطلب أو أُلغي.') }}</p></div>
            @php $cur = $lock ?? 'merchant'; @endphp
            <div class="space-y-2">
                @foreach (['merchant' => ['يختاره التاجر', 'يظهر الخيار في إعدادات كل متجر، والافتراضي «عند وصول الطلب».'], 'order' => ['عند وصول الطلب لكل المتاجر', 'تُحجز الكمية فور الطلب، ويُخفى الخيار عن التجار.'], 'accept' => ['عند قبول الطلب لكل المتاجر', 'تُحجز الكمية عندما يقبل التاجر الطلب، ويُخفى الخيار عن التجار.']] as $k => [$label, $hint])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                        <input type="radio" name="reserve" value="{{ $k }}" class="mt-1" required @checked($cur === $k)>
                        <span><span class="block font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('reserve')<p class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
        <div class="card space-y-2 text-sm">
            <h2 class="font-bold">{{ __('اختيار المتاجر الآن') }}</h2>
            @foreach (\App\Models\OnlineStore::RESERVE_ON as $k => $label)
                <div class="flex justify-between"><span>{{ __($label) }}</span><span class="font-semibold tabular-nums">{{ (int) ($counts[$k] ?? 0) }}</span></div>
            @endforeach
            @if ($lock)<p class="text-xs text-slate-500">{{ __('مثبّت الآن «:value» لكل المتاجر، واختيار التاجر محفوظ ويعود عند الرجوع إلى «يختاره التاجر».', ['value' => __(\App\Models\OnlineStore::RESERVE_ON[$lock])]) }}</p>@endif
        </div>
    </div>

    {{-- قنوات الفرع (TAS-3866): إعداد عام، ويُثبَّت لمنشأة بعينها من «ضوابط البيع» في صفحتها --}}
    <form method="POST" action="{{ route('admin.store-settings.branch-channels') }}" class="card mt-4 space-y-4" id="branch-channels" data-channels-mode="{{ $channelsMode }}">
        @csrf @method('PUT')
        <div>
            <h2 class="font-bold">{{ __('قنوات البيع في الفرع') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('قنوات الفرع: محل فعلي، ومتجر إلكتروني، ومنيو إلكتروني. وكل فرع يُحسب في اشتراك التاجر أيًّا كانت قنواته. ولمنشأة بعينها ثبّت غير هذا من «ضوابط البيع» في صفحتها.') }}</p>
        </div>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (['multi' => 'يختار التاجر قناة أو اثنتين أو الثلاث على الفرع نفسه، مثل محل له متجر إلكتروني ومنيو.', 'single' => 'لكل فرع قناة واحدة، فالمتجر الإلكتروني أو المنيو بجانب المحل فرع مستقل يُحسب في الاشتراك. والفروع القائمة تبقى كما هي حتى تُعدَّل قنواتها.'] as $k => $hint)
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                    <input type="radio" name="mode" value="{{ $k }}" class="mt-1" required @checked($channelsMode === $k)>
                    <span><span class="block font-semibold">{{ __(\App\Services\BranchChannels::MODES[$k]) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                </label>
            @endforeach
        </div>
        @error('mode')<p class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
        <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>

    {{-- فئات النشاط للمنشأة الجديدة قبل التوثيق (TAS-2972) --}}
    <form method="POST" action="{{ route('admin.store-settings.activity-access') }}" class="card mt-4 space-y-4" id="activity-access" data-aa-defaults="{{ $access['locked'] ? 'locked' : 'open' }}">
        @csrf @method('PUT')
        <div>
            <h2 class="font-bold">{{ __('فئات النشاط للمنشأة الجديدة') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('ما يُسمح للمنشأة الجديدة قبل توثيقها. بعد التوثيق تضبط المنصة فئات كل منشأة من صفحتها حسب سجلها التجاري.') }}</p>
        </div>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ([0 => ['مفتوحة', 'تبدأ المنشأة بكل فئات النشاط.'], 1 => ['مقفلة على فئة نشاطها', 'تبدأ بفئة النشاط الذي اختارته في التسجيل، ومعها الفئات المحددة أدناه.']] as $v => [$label, $hint])
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                    <input type="radio" name="locked" value="{{ $v }}" class="mt-1" required @checked((int) $access['locked'] === $v)>
                    <span><span class="block font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                </label>
            @endforeach
        </div>
        <div>
            <span class="label">{{ __('فئات مسموحة دائمًا مع فئة النشاط (اختياري)') }}</span>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (\App\Support\ActivityCatalog::SECTORS as $key => $sector)
                    <label class="fd-check"><input type="checkbox" name="sectors[]" value="{{ $key }}" @checked(in_array($key, $access['sectors'], true))><span class="font-medium">{{ __($sector['label']) }}</span></label>
                @endforeach
            </div>
        </div>
        {{-- TAS-3141 --}}
        <label class="fd-check" data-aa-freeze><input type="hidden" name="freeze" value="0"><input type="checkbox" name="freeze" value="1" @checked($access['freeze'])>
            <span><span class="block font-medium">{{ __('تغيير النشاط بعد إنشاء المنشأة بطلب فقط') }}</span><span class="text-xs text-slate-500">{{ __('لا يضيف التاجر نشاطًا ولا يغيّر نوعه ولا يوقفه مباشرة، بل يرسل طلبًا يُقبل أو يُرفض بسبب من صفحة المتجر.') }}</span></span></label>
        <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>
</x-layouts.admin>
