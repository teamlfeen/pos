<x-layouts.admin title="الرسائل النصية" subtitle="مزوّد الرسائل لرمز التحقق عند دخول عملاء المتاجر الإلكترونية. بلا مزوّد يُتم العملاء الطلب كضيوف ويختفي زر الدخول.">
    @php $on = $active['driver'] !== 'log'; @endphp
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.sms.update') }}" class="card space-y-4 lg:col-span-2">
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('المزوّد') }}</h2>
            <div>
                <label class="label" for="sms-driver">{{ __('المزوّد') }}</label>
                <select id="sms-driver" name="driver" class="input" onchange="document.getElementById('sms-url').closest('div').classList.toggle('hidden', this.value !== 'madar')">
                    <option value="">{{ __('موقوف (بلا رسائل)') }}</option>
                    @foreach (\App\Support\Sms::DRIVERS as $k => $name)
                        <option value="{{ $k }}" @selected(old('driver', $saved['driver'] ?? '') === $k)>{{ __($name) }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">{{ __('المدار التقنية هي المزوّد المستخدم في إقامتك (app.mobile.net.sa).') }}</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="sms-key">{{ __('مفتاح الربط (API Key)') }}</label>
                    <input id="sms-key" name="key" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ $hasKey ? __('•••••••• محفوظ — اتركه فارغًا لإبقائه') : '' }}">
                </div>
                <div>
                    <label class="label" for="sms-sender">{{ __('اسم المرسل') }}</label>
                    <input id="sms-sender" name="sender" class="input" dir="ltr" maxlength="20" value="{{ old('sender', $saved['sender'] ?? '') }}" placeholder="LFEEN">
                    <p class="mt-1 text-xs text-slate-500">{{ __('كما اعتمدته شركة الرسائل بالضبط.') }}</p>
                </div>
            </div>
            <div class="{{ old('driver', $saved['driver'] ?? '') === 'madar' ? '' : 'hidden' }}">
                <label class="label" for="sms-url">{{ __('رابط الإرسال') }} <span class="font-normal text-slate-400">{{ __('(اختياري)') }}</span></label>
                <input id="sms-url" name="url" class="input font-mono" dir="ltr" value="{{ old('url', $saved['url'] ?? '') }}" placeholder="{{ \App\Support\Sms::MADAR_URL }}">
            </div>
            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>

        <div class="space-y-5">
            <div class="card">
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الإرسال') }}</dt><dd><span class="badge {{ $on ? 'badge-good' : 'badge-warn' }}">{{ $on ? __('يعمل') : __('موقوف') }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المزوّد') }}</dt><dd>{{ $on ? __(\App\Support\Sms::DRIVERS[$active['driver']]) : '—' }}@if ($on && $active['source'] === 'env') <span class="text-xs text-slate-400">{{ __('(من ملف البيئة)') }}</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('اسم المرسل') }}</dt><dd dir="ltr">{{ $on ? $active['sender'] : '—' }}</dd></div>
                    @if ($balance !== null)<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الرصيد') }}</dt><dd class="font-bold tabular-nums">{{ __(':n رسالة', ['n' => number_format($balance)]) }}</dd></div>@endif
                </dl>
            </div>
            <form method="POST" action="{{ route('admin.sms.test') }}" class="card space-y-3">
                @csrf
                <h2 class="font-bold">{{ __('رسالة تجريبية') }}</h2>
                <div>
                    <label class="label" for="sms-test">{{ __('الجوال') }}</label>
                    <input id="sms-test" name="phone" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="05xxxxxxxx" value="{{ old('phone') }}" required>
                </div>
                <button class="btn btn-ghost w-full" @disabled(! $on)>{{ __('إرسال') }}</button>
            </form>
        </div>
    </div>

    {{-- مزوّدات التجار الخاصة (TAS-3868): يربط التاجر حسابه واسم مرسله من «رصيد الرسائل»، والمنصة تسمح أو تمنع للكل، ولمنشأة من ضوابطها --}}
    <form method="POST" action="{{ route('admin.sms.own') }}" class="card mt-5 flex flex-wrap items-center gap-4" id="own-sms" data-own-sms="{{ $ownAllowed ? 'on' : 'off' }}">
        @csrf @method('PUT')
        <input type="hidden" name="allowed" value="{{ $ownAllowed ? 0 : 1 }}">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold">{{ __('مزوّد رسائل خاص بالتاجر') }}</h2>
                <span class="badge {{ $ownAllowed ? 'badge-good' : 'badge-bad' }}">{{ $ownAllowed ? __('مسموح') : __('ممنوع') }}</span>
                <span class="text-xs text-slate-500">{{ __(':n منشأة ربطت مزوّدها', ['n' => $ownCount]) }}</span>
            </div>
            <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('يربط التاجر حسابه لدى مزوّد رسائل واسم المرسل الخاص به من «رصيد الرسائل»، فتُرسل رسائل منشأته من حسابه بلا خصم من رصيدها، ولا يعمل إلا بعد رسالة تجريبية ناجحة. المنع يُرجع رسائل الكل إلى مزوّد المنصة وحدودها، ولمنشأة بعينها من ضوابطها في صفحتها.') }}</p>
        </div>
        <button class="btn {{ $ownAllowed ? 'btn-ghost text-rose-600 dark:text-rose-400' : 'btn-primary' }}" @if ($ownAllowed) onclick="return confirm(@js(__('منع مزوّدات التجار الخاصة؟ تُرسل رسائلهم عبر مزوّد المنصة.')))" @endif>{{ $ownAllowed ? __('منعه للجميع') : __('السماح للتجار') }}</button>
    </form>

    {{-- دول أرقام الجوال في المتاجر (TAS-2831): السعودية دائمًا، والباقي اختياري --}}
    @php $phoneOn = \App\Support\Countries::enabled(); @endphp
    <form method="POST" action="{{ route('admin.sms.countries') }}" class="card mt-5 space-y-4" id="countries" data-phone-countries>
        @csrf @method('PUT')
        <div>
            <h2 class="font-bold">{{ __('دول أرقام الجوال') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('تظهر في حقل الجوال بالمتاجر (الدخول، والإتمام، وطلب التوفر) بعلم كل دولة ورمزها. السعودية مفعّلة دائمًا، وإذا لم تختر غيرها يظهر رمزها وحده دون قائمة.') }}</p>
        </div>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (\App\Support\Countries::ALL as $code => [$ar, $en, $dial])
                <label @class(['flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700', 'opacity-70' => $code === 'SA'])>
                    <input type="checkbox" name="codes[]" value="{{ $code }}" @checked(in_array($code, $phoneOn, true)) @disabled($code === 'SA')>
                    <span aria-hidden="true">{{ \App\Support\Countries::flag($code) }}</span><span class="flex-1">{{ app()->getLocale() === 'en' ? $en : $ar }}</span><span class="tabular-nums text-slate-500" dir="ltr">+{{ $dial }}</span>
                </label>
            @endforeach
        </div>
        <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ الدول') }}</button></div>
    </form>
</x-layouts.admin>
