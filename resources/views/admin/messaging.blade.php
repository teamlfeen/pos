<x-layouts.admin title="رصيد الرسائل" subtitle="الرسائل الأساسية (الدخول والتحقق وروابط الدفع) على المنصة حتى الحد اليومي لكل متجر، والثانوية (التذكير والتنبيه وطلب التقييم) من رصيد المتجر.">
    @php
        $num = fn ($v, $d = 2) => number_format((float) $v, $d);
        $revenue = (float) ($secondary->revenue ?? 0) + (float) ($basic->revenue ?? 0);
        $cost = (float) ($secondary->platform_cost ?? 0) + (float) ($basic->platform_cost ?? 0);
    @endphp

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label class="label" for="msg-month">{{ __('الشهر') }}</label><input id="msg-month" type="month" name="month" class="input" value="{{ $month }}"></div>
        <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('عرض') }}</button>
    </form>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-report>
        <x-stat :label="__('رسائل أساسية على المنصة')" :value="number_format((int) ($basic->n ?? 0))" :hint="__('تكلفتها :amount ريال', ['amount' => $num($basic->platform_cost ?? 0)])" />
        <x-stat :label="__('رسائل ثانوية من رصيد المتاجر')" :value="number_format((int) ($secondary->n ?? 0))" :hint="__(':n لم تُرسل لنفاد الرصيد', ['n' => $blocked])" />
        <x-stat :label="__('الإيراد من الرسائل')" :value="$num($revenue)" :money="true" :hint="__('التكلفة :cost · الفرق :margin', ['cost' => $num($cost), 'margin' => $num($revenue - $cost)])" :tone="$revenue - $cost < 0 ? 'bad' : null" />
        <x-stat :label="__('الشحن هذا الشهر')" :value="$num($topups)" :money="true" :hint="__('منح المنصة :granted · أرصدة المتاجر الآن :out', ['granted' => $num($granted), 'out' => $num($outstanding)])" />
    </div>

    <form method="POST" action="{{ route('admin.messaging.update') }}" class="card mt-5 space-y-5" data-pricing>
        @csrf @method('PUT')
        <h2 class="font-bold">{{ __('الأسعار والحدود') }}</h2>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('القناة') }}</th><th>{{ __('السعر على المتجر') }}</th><th>{{ __('تكلفة المزوّد على المنصة') }}</th></tr></thead>
                <tbody>
                @foreach (\App\Services\MessageCredits::CHANNELS as $c => $label)
                    <tr>
                        <td class="whitespace-nowrap">{{ __($label) }}@if ($c !== 'sms') <span class="text-xs text-slate-500">{{ __('(قريبًا)') }}</span>@endif</td>
                        <td><div class="flex items-center gap-2"><input name="price[{{ $c }}]" type="number" step="0.001" min="0" class="input w-32" value="{{ old("price.$c", $settings['price'][$c]) }}" required aria-label="{{ __('السعر على المتجر') }}"><x-sar /></div></td>
                        <td><div class="flex items-center gap-2"><input name="cost[{{ $c }}]" type="number" step="0.001" min="0" class="input w-32" value="{{ old("cost.$c", $settings['cost'][$c]) }}" required aria-label="{{ __('تكلفة المزوّد على المنصة') }}"><x-sar /></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{-- الرسائل الأساسية على المنصة حسب خدمات الاشتراك وفروعه (TAS-3498) --}}
        <fieldset class="min-w-0 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-basic-tiers>
            <legend class="px-1 text-sm font-bold">{{ __('الرسائل الأساسية المجانية حسب الخدمات') }}</legend>
            <p class="text-xs text-slate-500">{{ __('رمز الدخول والتحقق وروابط الدفع. ما زاد على الحد يُخصم من رصيد المتجر، ولا يتوقف الإرسال إلا بنفاد الرصيد.') }}</p>
            <div class="mt-3 overflow-x-auto">
                <table class="table text-sm">
                    <thead><tr><th>{{ __('الاشتراك') }}</th><th>{{ __('الحد اليومي') }}</th><th>{{ __('الحد الشهري') }}</th></tr></thead>
                    <tbody>
                    @foreach ([__('خدمة واحدة'), __('خدمتان'), __('ثلاث خدمات')] as $i => $label)
                        <tr><td class="whitespace-nowrap">{{ $label }}</td>
                            <td><input name="basic_tiers[{{ $i }}][daily]" type="number" min="0" class="input w-28" value="{{ old("basic_tiers.$i.daily", $settings['basic_tiers'][$i]['daily'] ?? 0) }}" required aria-label="{{ __('الحد اليومي') }}"></td>
                            <td><input name="basic_tiers[{{ $i }}][monthly]" type="number" min="0" class="input w-28" value="{{ old("basic_tiers.$i.monthly", $settings['basic_tiers'][$i]['monthly'] ?? 0) }}" required aria-label="{{ __('الحد الشهري') }}"></td></tr>
                    @endforeach
                        <tr><td class="whitespace-nowrap">{{ __('كل فرع إضافي') }}</td>
                            <td><input name="basic_branch[daily]" type="number" min="0" class="input w-28" value="{{ old('basic_branch.daily', $settings['basic_branch']['daily']) }}" required aria-label="{{ __('الحد اليومي') }}"></td>
                            <td><input name="basic_branch[monthly]" type="number" min="0" class="input w-28" value="{{ old('basic_branch.monthly', $settings['basic_branch']['monthly']) }}" required aria-label="{{ __('الحد الشهري') }}"></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="mt-3 max-w-xs">
                <label class="label" for="phone-hourly">{{ __('حد الرقم الواحد في الساعة') }}</label>
                <input id="phone-hourly" name="phone_hourly" type="number" min="0" class="input" value="{{ old('phone_hourly', $settings['phone_hourly']) }}" required>
                <p class="mt-1 text-xs text-slate-500">{{ __('حماية من الإساءة: بعده لا يُرسل رمز آخر إلى الرقم نفسه في الساعة.') }}</p>
            </div>
        </fieldset>
        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="label" for="basic-daily">{{ __('الحد اليومي للرسائل الأساسية (الاشتراك القديم بالباقة)') }}</label>
                <input id="basic-daily" name="basic_daily" type="number" min="0" class="input" value="{{ old('basic_daily', $settings['basic_daily']) }}" required>
                <p class="mt-1 text-xs text-slate-500">{{ __('يمنع إساءة الاستخدام. ما زاد عليه يُخصم من رصيد المتجر.') }}</p>
            </div>
            <div>
                <label class="label" for="low-alert">{{ __('حد تنبيه الرصيد المنخفض') }}</label>
                <div class="flex items-center gap-2"><input id="low-alert" name="low_alert" type="number" step="0.01" min="0" class="input" value="{{ old('low_alert', $settings['low_alert']) }}" required><x-sar /></div>
                <p class="mt-1 text-xs text-slate-500">{{ __('الافتراضي لكل متجر، ويغيّره التاجر من صفحته.') }}</p>
            </div>
            <div>
                <label class="label" for="welcome">{{ __('الرصيد الترحيبي') }}</label>
                <div class="flex items-center gap-2"><input id="welcome" name="welcome" type="number" step="0.01" min="0" class="input" value="{{ old('welcome', $settings['welcome']) }}" required><x-sar /></div>
                <p class="mt-1 text-xs text-slate-500">{{ __('يُمنح لكل متجر جديد عند التسجيل. صفر يوقفه.') }}</p>
            </div>
        </div>
        <div>
            <p class="label">{{ __('باقات الشحن') }}</p>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (range(0, 5) as $i)
                    @php $p = $settings['packs'][$i] ?? null; @endphp
                    <div class="flex items-center gap-2 rounded-xl border border-slate-200 p-2 dark:border-slate-800">
                        <input name="packs[{{ $i }}][amount]" type="number" step="1" min="1" class="input" placeholder="{{ __('المبلغ') }}" value="{{ old("packs.$i.amount", $p ? (int) $p['amount'] : '') }}" aria-label="{{ __('مبلغ الباقة') }}">
                        <input name="packs[{{ $i }}][bonus]" type="number" step="0.5" min="0" max="100" class="input w-24" placeholder="{{ __('مكافأة %') }}" value="{{ old("packs.$i.bonus", $p ? $p['bonus'] : '') }}" aria-label="{{ __('رصيد إضافي %') }}">
                    </div>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('اترك المبلغ فارغًا لحذف الباقة. المكافأة نسبة رصيد إضافي تُمنح فوق المبلغ.') }}</p>
        </div>
        {{-- مبلغ يختاره التاجر (TAS-3143): رصيده الإضافي حسب شريحة الباقات --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-custom-topup>
            <div>
                <label class="label" for="custom-min">{{ __('أقل مبلغ يختاره التاجر') }}</label>
                <div class="flex items-center gap-2"><input id="custom-min" name="custom_min" type="number" step="1" min="1" max="100000" class="input" value="{{ old('custom_min', \App\Services\MessageCredits::money($settings['custom_min'])) }}"><x-sar /></div>
            </div>
            <div>
                <label class="label" for="custom-max">{{ __('أعلى مبلغ يختاره التاجر') }}</label>
                <div class="flex items-center gap-2"><input id="custom-max" name="custom_max" type="number" step="1" min="1" max="100000" class="input" value="{{ old('custom_max', \App\Services\MessageCredits::money($settings['custom_max'])) }}"><x-sar /></div>
            </div>
            <p class="self-end text-xs text-slate-500 lg:pb-3">{{ __('يشحن التاجر أي مبلغ بينهما بجانب الباقات، ورصيده الإضافي نسبة أكبر باقة لا يزيد مبلغها عليه.') }}</p>
        </div>
        <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>

    <h2 class="mb-3 mt-8 text-lg font-bold">{{ __('أكثر المتاجر إرسالًا') }}</h2>
    <div class="card overflow-x-auto !p-0" data-stores>
        <table class="table">
            <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('المرسلة') }}</th><th>{{ __('لم تُرسل') }}</th><th>{{ __('المخصوم من رصيده') }}</th><th>{{ __('التكلفة على المنصة') }}</th></tr></thead>
            <tbody>
            @forelse ($stores as $s)
                @php $e = $names[$s->establishment_id] ?? null; @endphp
                <tr class="whitespace-nowrap">
                    <td>@if ($e)<a class="underline" href="{{ route('admin.stores.show', $e) }}#message-credits">{{ $e->name }}</a>@else — @endif</td>
                    <td class="tabular-nums">{{ number_format((int) $s->sent_count) }}</td>
                    <td class="tabular-nums">{{ number_format((int) $s->blocked_count) }}</td>
                    <td><bdi>{{ $num($s->revenue) }}</bdi> <x-sar /></td>
                    <td><bdi>{{ $num($s->platform_cost) }}</bdi> <x-sar /></td>
                </tr>
            @empty
                <x-empty-row :cols="5" :filtered="false">{{ __('لا رسائل في هذا الشهر.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
